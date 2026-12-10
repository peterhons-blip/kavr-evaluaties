<?php

namespace App\Http\Controllers;

use App\Models\{School,User,StudentSchoolYear};
use App\Support\{SchoolAccess,TeachingAssignments};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StaffTeachingController extends Controller
{
    public function index(Request $r)
    {
        $platform=$r->routeIs('platform.staff-teaching.*');
        $actor=$r->user();
        abort_unless($actor?->is_active,403);
        $f=$r->validate([
            'school_id'=>['nullable','integer','min:1'],'teacher_id'=>['nullable','integer','min:1'],
            'school_year'=>['nullable','regex:/^20[0-9]{2}-20[0-9]{2}$/D'],
            'q'=>['nullable','string','max:120'],'subject_id'=>['nullable','integer','min:1'],
            'location_id'=>['nullable','integer','min:1'],
            'status'=>['nullable','in:all,teaching,without,attention,inactive'],
            'sort'=>['nullable','in:name,students,assignments,groups,pending'],
            'page'=>['nullable','integer','min:1'],
        ]);
        if ($platform) {
            abort_unless($actor->isPlatformAdmin(),403);
            $schools=School::orderByDesc('is_active')->orderBy('name')->get();
            $school=isset($f['school_id'])?$schools->firstWhere('id',(int)$f['school_id']):$schools->first();
            abort_if(isset($f['school_id'])&&!$school,404);
        } else {
            $school=School::findOrFail($r->session()->get('active_school_id'));
            abort_unless(SchoolAccess::allows($actor,$school,'users.view') && SchoolAccess::allows($actor,$school,'students.manage') &&
                (SchoolAccess::allows($actor,$school,'groups.manage') || SchoolAccess::allows($actor,$school,'school.settings')),403);
            abort_if(isset($f['school_id'])&&(int)$f['school_id']!==(int)$school->id,404);
            $schools=collect();
        }
        $layout=$platform?'layouts.platform':'layouts.school';
        $prefix=$platform?'platform':'school';
        $params=$platform&&$school?['school_id'=>$school->id]:[];
        $years=$school?StudentSchoolYear::where('school_id',$school->id)->distinct()->pluck('school_year')
            ->merge(DB::table('lesson_groups')->where('school_id',$school->id)->distinct()->pluck('school_year'))
            ->unique()->sortDesc()->values():collect();
        $year=$f['school_year']??$years->first()??'';
        abort_if($year!==''&&!$years->contains($year),404);
        if (isset($f['teacher_id'])) {
            abort_unless($school && $school->users()->where('users.id',$f['teacher_id'])->exists(),404);
            return redirect()->route($prefix.'.staff-teaching.show',$params+['user'=>$f['teacher_id']]+(isset($f['school_year'])?['school_year'=>$year]:[]));
        }
        $subjects=collect();$locations=collect();$rows=collect();
        if ($school) {
            $id=$school->id;
            $members=$school->users()->orderBy('last_name')->orderBy('first_name')->orderBy('users.id')->get();
            $roles=$school->roles()->pluck('name','slug');
            $base=TeachingAssignments::base($school)->where('y.school_year',$year);
            $active=TeachingAssignments::active(clone $base);
            $totals=(clone $active)->groupBy('a.teacher_user_id')->selectRaw("a.teacher_user_id, COUNT(*) AS assignments, COUNT(DISTINCT s.id) AS students, SUM(CASE WHEN v.evaluation_type='icj' THEN 1 ELSE 0 END) AS icj, SUM(CASE WHEN v.evaluation_type='kcj' THEN 1 ELSE 0 END) AS kcj")->get()->keyBy('teacher_user_id');
            $current=(clone $base)->whereNull('a.ended_at')->groupBy('a.teacher_user_id')->selectRaw('a.teacher_user_id, COUNT(*) AS n')->pluck('n','teacher_user_id');
            $grouped=TeachingAssignments::memberships($school)->where('lg.school_year',$year)->groupBy('a.teacher_user_id')->selectRaw('a.teacher_user_id, COUNT(DISTINCT a.id) AS n')->pluck('n','teacher_user_id');
            $ownerGroups=DB::table('lesson_groups')->where('school_id',$id)->where('school_year',$year)->whereNull('archived_at')->get(['id as group_id','teacher_user_id']);
            $groups=$ownerGroups->merge(TeachingAssignments::memberships($school)->where('y.school_year',$year)->distinct()->get(['lg.id as group_id','a.teacher_user_id']))
                ->groupBy('teacher_user_id')->map(fn($set)=>$set->unique('group_id')->count());
            $combinations=(clone $active)->distinct()->get(['a.teacher_user_id','v.id as subject_id','v.name as subject_name','v.discipline','v.evaluation_type','l.id as location_id','l.name as location_name']);
            $subjects=$combinations->unique('subject_id')->sortBy('subject_name')->values();
            $locations=$combinations->unique('location_id')->sortBy('location_name')->values();
            $byTeacher=$combinations->groupBy('teacher_user_id');
            foreach ($members as $person) {
                $t=$totals->get($person->id);
                $combos=$byTeacher->get($person->id,collect());
                $assignments=(int)($t->assignments??0);
                $pending=max(0,(int)($t->kcj??0)-(int)$grouped->get($person->id,0));
                $attention=max(0,(int)$current->get($person->id,0)-$assignments);
                $rows->push([
                    'person'=>$person,'role'=>$roles->get($person->pivot->role,$person->pivot->role),
                    'active'=>(bool)($school->is_active && $person->is_active && $person->pivot->is_active && !$person->pivot->dko3_hidden_at),
                    'students'=>(int)($t->students??0),'assignments'=>$assignments,'icj'=>(int)($t->icj??0),'kcj'=>(int)($t->kcj??0),
                    'groups'=>(int)$groups->get($person->id,0),'pending'=>$pending,'attention'=>$attention,
                    'combos'=>$combos,'subjects'=>$combos->unique('subject_id')->sortBy('subject_name')->values(),
                    'locations'=>$combos->unique('location_id')->sortBy('location_name')->values(),
                ]);
            }
        }
        $stats=['staff'=>$rows->count(),'teaching'=>$rows->where('assignments','>',0)->count(),
            'groups'=>$rows->sum('groups'),'pending'=>$rows->sum('pending')];
        $status=$f['status']??'all';$sort=$f['sort']??'name';$search=trim($f['q']??'');
        $terms=preg_split('/\s+/u',mb_strtolower($search),-1,PREG_SPLIT_NO_EMPTY);
        $rows=$rows->filter(function($row)use($f,$status,$terms){
            if ($status==='teaching' && !$row['assignments']) return false;
            if ($status==='without' && (!$row['active'] || $row['assignments'])) return false;
            if ($status==='inactive' && $row['active']) return false;
            if ($status==='attention' && !$row['pending'] && !$row['attention']) return false;
            if (isset($f['subject_id']) || isset($f['location_id'])) {
                if (!$row['combos']->contains(fn($c)=>(!isset($f['subject_id'])||(int)$c->subject_id===(int)$f['subject_id']) && (!isset($f['location_id'])||(int)$c->location_id===(int)$f['location_id']))) return false;
            }
            $p=$row['person'];
            $haystack=mb_strtolower($p->full_name.' '.$p->name.' '.$row['role'].' '.$row['subjects']->pluck('subject_name')->implode(' ').' '.$row['subjects']->pluck('discipline')->implode(' ').' '.$row['locations']->pluck('location_name')->implode(' '));
            foreach ($terms as $term) if (!str_contains($haystack,$term)) return false;
            return true;
        });
        if ($sort!=='name') $rows=$rows->sortByDesc($sort);
        else $rows=$rows->sortBy(fn($row)=>!$row['active']?2:($row['assignments']?0:1));
        $page=(int)($f['page']??1);
        $rows=new \Illuminate\Pagination\LengthAwarePaginator($rows->forPage($page,50)->values(),$rows->count(),50,$page,['path'=>$r->url(),'query'=>$r->except('page')]);
        return response()->view('students.staff-teaching-index',compact('layout','prefix','platform','school','schools','params','years','year','stats','rows','subjects','locations','f','status','sort','search'))
            ->header('Cache-Control','private, no-store');
    }

    public function show(Request $r,int $user)
    {
        $platform=$r->routeIs('platform.staff-teaching.*');
        $f=$r->validate(['school_id'=>['nullable','integer','min:1'],'school_year'=>['nullable','regex:/^20[0-9]{2}-20[0-9]{2}$/D']]);
        $layout=$platform?'layouts.platform':'layouts.school';
        $prefix=$platform?'platform':'school';
        if ($platform) {
            abort_unless($r->user()?->is_active && $r->user()->isPlatformAdmin(),403);
            $person=User::findOrFail($user);
            $schools=$person->schools()->orderByDesc('schools.is_active')->orderBy('schools.name')->get();
            abort_if($schools->isEmpty(),404);
            if (isset($f['school_id'])) {
                $school=$schools->firstWhere('id',(int)$f['school_id'])??abort(404);
            } elseif ($schools->count()===1) {
                $school=$schools->first();
            } else {
                return response()->view('students.staff-teaching-school',compact('layout','person','schools'))
                    ->header('Cache-Control','private, no-store');
            }
        } else {
            $school=School::findOrFail($r->session()->get('active_school_id'));
            abort_unless(SchoolAccess::allows($r->user(),$school,'users.view') &&
                SchoolAccess::allows($r->user(),$school,'students.manage') &&
                (SchoolAccess::allows($r->user(),$school,'groups.manage') || SchoolAccess::allows($r->user(),$school,'school.settings')),403);
            $schools=collect();
        }
        $person=$school->users()->where('users.id',$user)->firstOrFail();
        $params=$platform?['school_id'=>$school->id]:[];
        $years=StudentSchoolYear::where('school_id',$school->id)->distinct()->pluck('school_year')
            ->merge(DB::table('lesson_groups')->where('school_id',$school->id)->where('teacher_user_id',$user)->distinct()->pluck('school_year'))
            ->unique()->sortDesc()->values();
        $year=$f['school_year']??$years->first()??'';
        $base=TeachingAssignments::base($school)->where('a.teacher_user_id',$user)->where('y.school_year',$year);
        $active=TeachingAssignments::active(clone $base);
        $membership=TeachingAssignments::memberships($school)->where('a.teacher_user_id',$user)->where('y.school_year',$year);
        $groupedIds=(clone $membership)->select('a.id');
        $unassigned=TeachingAssignments::groupStatus($school,clone $base,'ungrouped');
        $counts=[
            'students'=>(clone $active)->distinct()->count('s.id'),
            'assignments'=>(clone $active)->count('a.id'),
            'icj'=>(clone $active)->where('v.evaluation_type','icj')->count('a.id'),
            'kcj'=>(clone $active)->where('v.evaluation_type','kcj')->count('a.id'),
            'ungrouped'=>(clone $unassigned)->count('a.id'),
            'attention'=>(clone $base)->whereNull('a.ended_at')->count('a.id')-(clone $active)->count('a.id'),
        ];
        $combinations=(clone $active)->select('v.id as subject_id','v.name as subject_name','v.discipline','v.evaluation_type','d.name as domain_name','l.id as location_id','l.name as location_name')
            ->selectRaw('COUNT(*) as assignments, COUNT(DISTINCT s.id) as students')
            ->groupBy('v.id','v.name','v.discipline','v.evaluation_type','d.name','l.id','l.name')
            ->orderBy('d.name')->orderBy('v.name')->orderBy('v.discipline')->orderBy('l.name')->get();
        $pending=(clone $unassigned)->select('v.id as subject_id','l.id as location_id')->selectRaw('COUNT(*) as n')
            ->groupBy('v.id','l.id')->get()->keyBy(fn($v)=>$v->subject_id.'|'.$v->location_id);
        $groups=DB::table('lesson_groups as lg')
            ->join('education_subjects as v',fn($j)=>$j->on('v.id','=','lg.education_subject_id')->on('v.school_id','=','lg.school_id'))
            ->join('school_locations as l',fn($j)=>$j->on('l.id','=','lg.school_location_id')->on('l.school_id','=','lg.school_id'))
            ->where('lg.school_id',$school->id)->where(fn($q)=>$q->where('lg.teacher_user_id',$user)->orWhereIn('lg.id',(clone $membership)->select('lg.id')))->where('lg.school_year',$year)->whereNull('lg.archived_at')
            ->select('lg.*','v.name as subject_name','l.name as location_name')->orderBy('v.name')->orderBy('lg.name')->get();
        $members=(clone $membership)->groupBy('lg.id')->selectRaw('lg.id as group_id, COUNT(*) as n')->pluck('n','group_id');
        $recorded=DB::table('lesson_group_members')->where('school_id',$school->id)->whereIn('lesson_group_id',$groups->pluck('id'))->whereNull('ended_at')
            ->whereIn('student_subject_assignment_id',DB::table('student_subject_assignments')->where('school_id',$school->id)->where('teacher_user_id',$user)->select('id'))
            ->groupBy('lesson_group_id')->selectRaw('lesson_group_id, COUNT(*) as n')->pluck('n','lesson_group_id');
        $lessonSchedule=\App\Support\Dko3LessonSynchronizer::timetable(\App\Support\Dko3LessonSynchronizer::lessonRows($active));
        $counts['groups']=$groups->count();
        $counts['invalid_memberships']=max(0,$recorded->sum()-$members->sum());
        $counts['multiple_groups']=(clone $membership)->select('a.id')->groupBy('a.id')->havingRaw('COUNT(*) > 1')->get()->count();
        return response()->view('students.staff-teaching',compact('layout','platform','prefix','person','school','schools','params','years','year','counts','combinations','pending','groups','members','recorded','lessonSchedule'))
            ->header('Cache-Control','private, no-store');
    }
}
