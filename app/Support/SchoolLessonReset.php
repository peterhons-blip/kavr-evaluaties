<?php

namespace App\Support;

use App\Models\School;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Explicit school-year reset for the current pre-evaluation data model. */
final class SchoolLessonReset
{
    private function scope(School $school,string $year): array
    {
        $id=$school->id;
        $years=DB::table('student_school_years')->where('school_id',$id)->where('school_year',$year)->pluck('id');
        $enrollments=DB::table('student_subject_enrollments')->where('school_id',$id)->whereIn('student_school_year_id',$years)->orderBy('id')->pluck('id');
        $assignments=DB::table('student_subject_assignments')->where('school_id',$id)->whereIn('student_subject_enrollment_id',$enrollments)->orderBy('id')->pluck('id');
        $events=DB::table('student_subject_assignment_events')->where('school_id',$id)->whereIn('assignment_id',$assignments)->orderBy('id')->pluck('id');
        $groups=DB::table('lesson_groups')->where('school_id',$id)->where('school_year',$year)->orderBy('id')->pluck('id');
        $lessons=DB::table('dko3_lessons')->where('school_id',$id)->where('school_year',$year)->orderBy('id')->pluck('id');
        $aliases=DB::table('lesson_group_source_aliases')->where('school_id',$id)->whereIn('lesson_group_id',$groups)->whereIn('dko3_lesson_id',$lessons)->orderBy('id')->pluck('id');
        $members=DB::table('lesson_group_members')->where('school_id',$id)->whereIn('lesson_group_id',$groups)->orderBy('id')->pluck('id');
        $links=DB::table('dko3_lesson_assignments')->where('school_id',$id)->whereIn('dko3_lesson_id',$lessons)->orderBy('id')->pluck('id');
        $drafts=DB::table('dko3_subject_import_drafts')->where('school_id',$id)->where('school_year',$year)->where('status','draft')->orderBy('id')->pluck('id');
        return ['lesson_group_source_aliases'=>$aliases,'lesson_group_members'=>$members,'dko3_lesson_assignments'=>$links,'lesson_groups'=>$groups,'dko3_lessons'=>$lessons,
            'student_subject_assignment_events'=>$events,'student_subject_assignments'=>$assignments,'student_subject_enrollments'=>$enrollments,'drafts'=>$drafts];
    }

    public function preview(School $school,string $year): array
    {
        $scope=$this->scope($school,$year);
        $counts=array_map(fn($ids)=>$ids->count(),$scope);
        $blockers=[];
        if(DB::table('teaching_delegations')->where('school_id',$school->id)->where(fn($q)=>$q->where('school_year',$year)->orWhereIn('assignment_id',$scope['student_subject_assignments'])->orWhereIn('group_id',$scope['lesson_groups']))->exists())
            $blockers[]='Er bestaat historiek van vervangingen of co-teaching. Deze reset verwijdert geen dergelijke historiek.';
        // Do not delete unexpected cross-year dependencies even if schema cascades would allow it.
        if(DB::table('lesson_group_source_aliases')->where(fn($q)=>$q->whereIn('lesson_group_id',$scope['lesson_groups'])->orWhereIn('dko3_lesson_id',$scope['dko3_lessons']))->whereNotIn('id',$scope['lesson_group_source_aliases'])->exists()
            || DB::table('lesson_group_members')->whereIn('student_subject_assignment_id',$scope['student_subject_assignments'])->whereNotIn('id',$scope['lesson_group_members'])->exists()
            || DB::table('dko3_lesson_assignments')->whereIn('assignment_id',$scope['student_subject_assignments'])->whereNotIn('id',$scope['dko3_lesson_assignments'])->exists()
            || DB::table('lesson_groups')->whereIn('dko3_lesson_id',$scope['dko3_lessons'])->whereNotIn('id',$scope['lesson_groups'])->exists()
            || DB::table('student_subject_assignment_events')->where(fn($q)=>$q->whereIn('assignment_id',$scope['student_subject_assignments'])->orWhereIn('related_assignment_id',$scope['student_subject_assignments']))->whereNotIn('id',$scope['student_subject_assignment_events'])->exists()
            || DB::table('student_subject_assignments')->whereIn('student_subject_enrollment_id',$scope['student_subject_enrollments'])->whereNotIn('id',$scope['student_subject_assignments'])->exists())
            $blockers[]='Er zijn afwijkende relaties buiten de geselecteerde school of het schooljaar.';
        // If future evaluation tables are added, this pre-evaluation reset must be reviewed.
        $tables=DB::connection()->getSchemaBuilder()->getTables();
        foreach($tables as $table){
            $name=$table['name'];
            if(in_array($name,['evaluation_periods'],true))continue;
            if(preg_match('/(?:^|_)(evaluations|evaluation_results|assessment_results|assessments|reports|report_cards)(?:_|$)/i',$name)){
                $blockers[]='Er is een evaluatie- of rapportmodule aanwezig. Deze reset moet eerst opnieuw technisch worden beoordeeld.';break;
            }
        }
        return ['scope'=>$scope,'counts'=>$counts,'blockers'=>$blockers,'hash'=>hash('sha256',json_encode([$school->id,$year,$scope,$blockers],JSON_THROW_ON_ERROR))];
    }

    public function execute(School $school,string $year,array $preview): void
    {
        if($preview['blockers'])throw ValidationException::withMessages(['reset'=>implode(' ',$preview['blockers'])]);
        foreach($preview['scope'] as $table=>$ids){
            if($table==='drafts'){
                DB::table('dko3_subject_import_drafts')->where('school_id',$school->id)->where('school_year',$year)->whereIn('id',$ids)->where('status','draft')
                    ->update(['status'=>'cancelled','payload'=>null,'revision'=>DB::raw('revision+1'),'updated_at'=>now()]);
            } else {
                DB::table($table)->where('school_id',$school->id)->whereIn('id',$ids)->delete();
            }
        }
        AccessAudit::record('dko3.school_year.lessons.reset',$school,null,['school_year'=>$year,'counts'=>$preview['counts']]);
    }
}
