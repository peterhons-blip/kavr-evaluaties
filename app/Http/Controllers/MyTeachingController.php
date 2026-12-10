<?php

namespace App\Http\Controllers;

use App\Models\{School,User,StudentSchoolYear};
use App\Support\{AccessAudit,SchoolAccess,TeachingAccess,TeachingAssignments,TeachingDelegations};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MyTeachingController extends Controller
{
    public function index(Request $request)
    {
        $school=School::findOrFail($request->session()->get('active_school_id'));
        abort_unless(TeachingAccess::eligible($request->user(),$school),403);
        return $this->render($request,$school,$request->user(),false,false);
    }

    public function preview(Request $request,int $user)
    {
        $platform=$request->routeIs('platform.teaching.preview');
        $school=School::findOrFail($platform?$request->validate(['school_id'=>['required','integer','min:1']])['school_id']:$request->session()->get('active_school_id'));
        abort_unless(TeachingAccess::canPreview($request->user(),$school,$platform),403);
        $person=$school->users()->where('users.id',$user)->firstOrFail();
        abort_unless(TeachingAccess::eligible($person,$school),403);
        $response=$this->render($request,$school,$person,true,$platform);
        AccessAudit::record('teaching.preview.viewed',$school,$person,['mode'=>'read_only']);
        return $response;
    }

    private function render(Request $request,School $school,User $person,bool $preview,bool $platform)
    {
        $canStudents=SchoolAccess::allows($person,$school,'students.view');
        $canGroups=SchoolAccess::allows($person,$school,'groups.view');
        $filters=$request->validate([
            'view'=>['nullable','in:overview,students,groups'],
            'school_year'=>['nullable','regex:/^20[0-9]{2}-20[0-9]{2}$/D'],
            'group_id'=>['nullable','integer','min:1'],
            'student_id'=>['nullable','integer','min:1'],
            'q'=>['nullable','string','max:120'],
            'type'=>['nullable','in:icj,kcj'],
            'subject_id'=>['nullable','integer','min:1'],
            'location_id'=>['nullable','integer','min:1'],
        ]);
        if(isset($filters['student_id'])){
            abort_unless($canStudents,403);
            $student=\App\Models\Student::where('school_id',$school->id)->findOrFail($filters['student_id']);
            return response()->view('students.show',app(StudentController::class)->teachingDossier($request,$school,$student,$person,$preview,$platform)->getData())->header('Cache-Control','private, no-store');
        }
        $view=$filters['view']??'overview';
        abort_if(($view==='students'&&!$canStudents)||($view==='groups'&&!$canGroups),403);
        $groupId=$filters['group_id']??null;
        abort_if($groupId && ($view!=='groups'||!$canGroups),403);
        $base=TeachingDelegations::personalAssignments($school,$person);
        $groupBase=TeachingDelegations::personalGroups($school,$person);
        $years=collect();
        if ($canStudents) $years=(clone $base)->distinct()->pluck('y.school_year');
        if ($canGroups) $years=$years->merge((clone $groupBase)->distinct()->pluck('lg.school_year'));
        $current=StudentSchoolYear::where('school_id',$school->id)->max('school_year');
        if ($current) $years->push($current);
        $years=$years->unique()->sortDesc()->values();
        $year=$filters['school_year']??$years->first()??'';
        $base->where('y.school_year',$year);
        $groupBase->where('lg.school_year',$year);
        $membership=TeachingDelegations::personalMemberships($school,$person)->where('y.school_year',$year);
        $counts=['students'=>null,'icj'=>null,'kcj'=>null,'groups'=>null,'ungrouped'=>null];
        if ($canStudents) {
            $counts['students']=(clone $base)->distinct()->count('s.id');
            $counts['icj']=(clone $base)->where('v.evaluation_type','icj')->count('a.id');
            $counts['kcj']=(clone $base)->where('v.evaluation_type','kcj')->count('a.id');
            if ($canGroups) $counts['ungrouped']=TeachingAssignments::groupStatus($school,clone $base,'ungrouped')->count('a.id');
        }
        $groups=collect();$group=null;$groupMembers=collect();$groupCounts=collect();
        if ($canGroups) {
            $groups=(clone $groupBase)->select('lg.*','v.name as subject_name','v.discipline','l.name as location_name','d.name as domain_name')
                ->orderBy('lg.weekday')->orderBy('lg.starts_at')->orderBy('lg.name')->get();
            $counts['groups']=$groups->count();
            if ($canStudents) $groupCounts=(clone $membership)->groupBy('lg.id')->selectRaw('lg.id as group_id, COUNT(DISTINCT s.id) as n')->pluck('n','group_id');
            if ($groupId) {
                $group=$groups->firstWhere('id',(int)$groupId)??abort(404);
                if ($canStudents) $groupMembers=(clone $membership)->where('lg.id',$group->id)
                    ->orderBy('s.last_name')->orderBy('s.first_name')->orderBy('a.grade_code')
                    ->get(['a.id','s.id as student_id','s.first_name','s.last_name','a.grade_code'])->unique(fn($row)=>$row->student_id.'|'.$row->grade_code)->values();
            }
        }
        $lessonSchedule=collect();$lessonSchedules=collect();
        if ($canStudents && $view==='overview') $lessonSchedule=\App\Support\Dko3LessonSynchronizer::timetable(\App\Support\Dko3LessonSynchronizer::lessonRows($base));
        $students=null;$subjects=collect();$locations=collect();$groupLinks=collect();
        if ($canStudents && $view==='students') {
            $subjects=(clone $base)->select('v.id','v.name','v.discipline')->distinct()->orderBy('v.name')->orderBy('v.discipline')->get();
            $locations=(clone $base)->select('l.id','l.name')->distinct()->orderBy('l.name')->get();
            $query=clone $base;
            foreach (['type'=>'v.evaluation_type','subject_id'=>'v.id','location_id'=>'l.id'] as $key=>$column)
                if (isset($filters[$key])) $query->where($column,$filters[$key]);
            foreach (preg_split('/[\s,]+/u',trim($filters['q']??''),-1,PREG_SPLIT_NO_EMPTY) as $term) {
                $like='%'.addcslashes($term,'%_\\').'%';
                $query->where(fn($q)=>$q->where('s.first_name','like',$like)->orWhere('s.last_name','like',$like)->orWhere('v.name','like',$like)->orWhere('v.discipline','like',$like));
            }
            $students=$query->select('a.id','a.teacher_user_id','a.grade_code','s.id as student_id','s.first_name','s.last_name','v.name as subject_name','v.discipline','v.evaluation_type','d.name as domain_name','l.name as location_name')
                ->orderBy('s.last_name')->orderBy('s.first_name')->orderBy('v.name')->orderBy('a.id')->paginate(50)->withQueryString();
            $lessonSchedules=\App\Support\Dko3LessonSynchronizer::lessonRows((clone $base)->whereIn('a.id',$students->pluck('id')))->groupBy('assignment_id');
            if ($canGroups) $groupLinks=(clone $membership)->whereIn('a.id',$students->pluck('id'))->get(['a.id as assignment_id','lg.id as group_id','lg.name as group_name'])->groupBy('assignment_id');
        }
        $sourceLessons=DB::table('dko3_lessons')->where('school_id',$school->id)->where('school_year',$year)->whereIn('id',$groups->pluck('dko3_lesson_id')->filter())->get()->keyBy('id');
        $grants=TeachingDelegations::grants($school,$person)->where('td.school_year',$year)->get();
        $groupGrants=$grants->whereNotNull('group_id')->keyBy('group_id');
        $individualGrants=$grants->whereNotNull('assignment_id')->keyBy('assignment_id');
        $teachingMode=true;
        $teachingPerson=$person;
        $teachingPreview=$preview;
        $teachingRoute=$preview?($platform?'platform.teaching.preview':'school.teaching.preview'):'school.my-teaching.index';
        $teachingParams=$preview?(['user'=>$person->id]+($platform?['school_id'=>$school->id]:[])):[];
        $teachingBack=$preview?route(($platform?'platform':'school').'.staff-teaching.show',$teachingParams):route('dashboard');
        return response()->view('school.my-teaching',compact('school','person','view','year','years','counts','groups','group','groupMembers','groupCounts','students','subjects','locations','groupLinks','groupGrants','individualGrants','canStudents','canGroups','filters','teachingMode','teachingPerson','teachingPreview','teachingRoute','teachingParams','teachingBack','lessonSchedule','lessonSchedules','sourceLessons'))->header('Cache-Control','private, no-store');
    }
}
