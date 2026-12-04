<?php

namespace App\Http\Controllers;

use App\Models\{School,User,StudentSchoolYear};
use App\Support\{SchoolAccess,TeachingAssignments};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StaffTeachingController extends Controller
{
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
            ->where('lg.school_id',$school->id)->where('lg.teacher_user_id',$user)->where('lg.school_year',$year)->whereNull('lg.archived_at')
            ->select('lg.*','v.name as subject_name','l.name as location_name')->orderBy('v.name')->orderBy('lg.name')->get();
        $members=(clone $membership)->groupBy('lg.id')->selectRaw('lg.id as group_id, COUNT(*) as n')->pluck('n','group_id');
        $recorded=DB::table('lesson_group_members')->where('school_id',$school->id)->whereIn('lesson_group_id',$groups->pluck('id'))->whereNull('ended_at')
            ->groupBy('lesson_group_id')->selectRaw('lesson_group_id, COUNT(*) as n')->pluck('n','lesson_group_id');
        $counts['groups']=$groups->count();
        $counts['invalid_memberships']=max(0,$recorded->sum()-$members->sum());
        $counts['multiple_groups']=(clone $membership)->select('a.id')->groupBy('a.id')->havingRaw('COUNT(*) > 1')->get()->count();
        return response()->view('students.staff-teaching',compact('layout','platform','prefix','person','school','schools','params','years','year','counts','combinations','pending','groups','members','recorded'))
            ->header('Cache-Control','private, no-store');
    }
}
