<?php

namespace App\Support;

use App\Models\School;

/** Recognize simultaneous teaching from explicit source data; never infer a permission from timing alone. */
final class Dko3CoTeaching
{
    public static function signature(int $student,int $subject,string $grade,int $location,string $schedule,?string $room): ?string
    {
        $meeting=Dko3LessonSynchronizer::singleMeeting(preg_replace('/\s+/u',' ',trim($schedule)));
        if($meeting['weekday']===null) return null;
        return implode('|',[$student,$subject,strtoupper($grade),$location,$meeting['weekday'],$meeting['starts_at'],$meeting['ends_at'],mb_strtolower(trim($room??''))]);
    }

    public static function fromImport(array $rows): array
    {
        $sets=[];
        foreach($rows as $r){
            $s=$r['source']??null;if(!$s)continue;
            $key=self::signature((int)$r['student_id'],(int)$r['subject_id'],$r['grade_code'],(int)$r['location_id'],$s['schedule'],$s['room']??null);
            if($key===null)continue;
            $sets[$key]['teacher_ids'][(int)$r['teacher_id']]=true;
            $sets[$key]['source_ids'][(string)$s['lesson_id']]=true;
            $sets[$key]['subject_id']=(int)$r['subject_id'];$sets[$key]['schedule']=$s['schedule'];
        }
        return array_values(array_map(fn($s)=>['teacher_ids'=>array_keys($s['teacher_ids']),'source_ids'=>array_keys($s['source_ids']),'subject_id'=>$s['subject_id'],'schedule'=>$s['schedule']],array_filter($sets,fn($s)=>count($s['teacher_ids'])>1)));
    }

    public static function fromStored(School $school,string $year): array
    {
        $base=TeachingAssignments::active(TeachingAssignments::base($school))->where('y.school_year',$year);
        $rows=(clone $base)->get(['a.id','a.grade_code','s.id as student_id','s.first_name','s.last_name','v.id as subject_id','v.name as subject_name','a.teacher_user_id','a.school_location_id','t.first_name as teacher_first','t.last_name as teacher_last'])->keyBy('id');
        $sets=[];
        foreach(Dko3LessonSynchronizer::lessonRows($base) as $lesson){
            $r=$rows->get($lesson->assignment_id);if(!$r)continue;
            $key=self::signature((int)$r->student_id,(int)$r->subject_id,$r->grade_code,(int)$r->school_location_id,$lesson->schedule,$lesson->room);
            if($key===null)continue;
            $sets[$key]['teacher_ids'][$r->teacher_user_id]=trim($r->teacher_first.' '.$r->teacher_last);
            $sets[$key]['source_ids'][$lesson->source_id]=true;
            $sets[$key]['assignment_ids'][$r->id]=true;
            $sets[$key]['student']=trim($r->first_name.' '.$r->last_name);
            $sets[$key]['subject']=$r->subject_name;$sets[$key]['schedule']=$lesson->schedule;$sets[$key]['location']=$lesson->location_name;$sets[$key]['room']=$lesson->room;
        }
        return array_values(array_filter($sets,fn($s)=>count($s['teacher_ids'])>1));
    }
}
