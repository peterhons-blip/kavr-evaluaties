<?php

namespace App\Support;

use App\Models\School;
use Illuminate\Support\Facades\DB;

final class SchoolDashboardSummary
{
    /** A lightweight summary; the full data quality inspection is only run on its own page. */
    public function education(School $school): array
    {
        $id=$school->id;
        $year=DB::table('student_school_years')->where('school_id',$id)->max('school_year');
        $groupYear=DB::table('lesson_groups')->where('school_id',$id)->max('school_year');
        $year=max($year??'', $groupYear??'');
        $summary=['year'=>$year,'enrolled'=>0,'students'=>0,'assignments'=>0,'teachers'=>0,'icj'=>0,'kcj'=>0,'ungrouped'=>0,'groups'=>0,'empty_groups'=>0,'no_assignment'=>0,'attention'=>0,'domains'=>collect(),'locations'=>collect(),'subjects'=>0,'source_lessons'=>0,'scheduled_assignments'=>0,'source_assignments'=>0,'co_teaching_groups'=>0,'weekdays'=>array_fill(1,7,0),'other_lessons'=>0,'last_import'=>null];
        if (!$year) return $summary;
        $base=TeachingAssignments::base($school)->where('y.school_year',$year);
        $active=TeachingAssignments::active(clone $base);
        $totals=(clone $active)->selectRaw("COUNT(*) AS assignments, COUNT(DISTINCT s.id) AS students, COUNT(DISTINCT a.teacher_user_id) AS teachers, SUM(CASE WHEN v.evaluation_type='icj' THEN 1 ELSE 0 END) AS icj, SUM(CASE WHEN v.evaluation_type='kcj' THEN 1 ELSE 0 END) AS kcj")->first();
        foreach (['assignments','students','teachers','icj','kcj'] as $key) $summary[$key]=(int)$totals->$key;
        $summary['enrolled']=DB::table('student_school_years as y')
            ->join('students as s',fn($j)=>$j->on('s.id','=','y.student_id')->on('s.school_id','=','y.school_id'))
            ->where('y.school_id',$id)->where('y.school_year',$year)->where('y.status','enrolled')->where('s.is_active',true)->whereNull('s.deleted_at')->distinct()->count('s.id');
        $summary['no_assignment']=max(0,$summary['enrolled']-$summary['students']);
        $summary['attention']=max(0,(clone $base)->whereNull('a.ended_at')->count()-$summary['assignments']);
        $grouped=TeachingAssignments::memberships($school)->where('lg.school_year',$year);
        $summary['ungrouped']=max(0,$summary['kcj']-(clone $grouped)->distinct()->count('a.id'));
        $summary['groups']=DB::table('lesson_groups')->where('school_id',$id)->where('school_year',$year)->whereNull('archived_at')->count();
        $summary['empty_groups']=max(0,$summary['groups']-(clone $grouped)->distinct()->count('lg.id'));
        $summary['domains']=(clone $active)->select('d.id','d.name')->selectRaw('COUNT(DISTINCT s.id) AS students, COUNT(*) AS assignments')
            ->groupBy('d.id','d.name')->orderByDesc('students')->orderBy('d.name')->get();
        $summary['locations']=(clone $active)->select('l.id','l.name')->selectRaw('COUNT(DISTINCT s.id) AS students, COUNT(*) AS assignments')
            ->groupBy('l.id','l.name')->orderByDesc('students')->orderBy('l.name')->limit(6)->get();
        $summary['subjects']=(clone $active)->distinct()->count('v.id');
        $lessonRows=Dko3LessonSynchronizer::lessonRows($active);
        $summary['source_assignments']=$lessonRows->pluck('assignment_id')->unique()->count();
        $summary['scheduled_assignments']=$lessonRows->filter(fn($r)=>trim((string)$r->schedule)!=='')->pluck('assignment_id')->unique()->count();
        $sourceLessons=$lessonRows->unique('lesson_id');
        $summary['source_lessons']=$sourceLessons->count();
        foreach($sourceLessons as $lesson){
            $day=Dko3LessonSynchronizer::singleMeeting((string)$lesson->schedule)['weekday'];
            if($day===null)$summary['other_lessons']++;
            else $summary['weekdays'][$day]++;
        }
        $summary['co_teaching_groups']=DB::table('lesson_group_source_aliases as ca')
            ->join('lesson_groups as lg',fn($j)=>$j->on('lg.id','=','ca.lesson_group_id')->on('lg.school_id','=','ca.school_id'))
            ->where('ca.school_id',$id)->where('lg.school_year',$year)->whereNull('lg.archived_at')
            ->whereIn('lg.id',(clone $grouped)->select('lg.id'))->distinct()->count('lg.id');
        $summary['last_import']=DB::table('dko3_subject_import_drafts')->where('school_id',$id)->where('school_year',$year)->where('status','committed')->max('updated_at');
        return $summary;
    }
}
