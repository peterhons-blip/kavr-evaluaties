<?php

namespace App\Support;

use App\Models\{School,Student,StudentSchoolYear,EducationSubject,EducationDomain,EducationDomainGrade,SchoolLocation,StudentSubjectEnrollment,StudentDomainEnrollment,StudentSubjectAssignment};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SubjectAssignmentManager
{
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['assignment'=>$message]);
    }

    public function event(School $school, StudentSubjectAssignment $assignment,string $action,?int $related=null): void
    {
        DB::table('student_subject_assignment_events')->insert([
            'school_id'=>$school->id,'assignment_id'=>$assignment->id,'actor_id'=>auth()->id(),
            'action'=>$action,'related_assignment_id'=>$related,'created_at'=>now(),
        ]);
        AccessAudit::record('student.assignment.'.$action,$school,null,['assignment_id'=>$assignment->id,'related_assignment_id'=>$related]);
    }

    public function end(School $school,StudentSubjectAssignment $assignment,?int $replacement=null): void
    {
        abort_unless((int)$assignment->school_id===(int)$school->id,404);
        if ($assignment->ended_at) $this->fail('Deze toewijzing is al beëindigd.');
        $assignment->update(['ended_at'=>now(),'manually_managed'=>true]);
        TeachingDelegations::revokeSource($school,'assignment_id',$assignment->id,'assignment_ended');
        // A terminated assignment can no longer confer membership. A replacement
        // or explicit restoration is not automatically placed into a group.
        $members=DB::table('lesson_group_members as gm')
            ->join('lesson_groups as lg',fn($j)=>$j->on('lg.id','=','gm.lesson_group_id')->on('lg.school_id','=','gm.school_id'))
            ->where('gm.school_id',$school->id)->where('gm.student_subject_assignment_id',$assignment->id)
            ->whereNull('gm.ended_at')->whereNull('lg.archived_at')->get(['gm.id','gm.lesson_group_id']);
        foreach($members as $member){
            DB::table('lesson_group_members')->where('school_id',$school->id)->where('id',$member->id)->update(['ended_at'=>now(),'updated_at'=>now()]);
            AccessAudit::record('lesson_group.member_ended',$school,null,['group_id'=>$member->lesson_group_id,'assignment_id'=>$assignment->id]);
        }

        $this->event($school,$assignment,$replacement?'replaced':'ended',$replacement);
    }

    /** Caller holds the school lock in a transaction. The original tuple is never edited. */
    public function save(School $school,array $data,?StudentSubjectAssignment $original=null): StudentSubjectAssignment
    {
        if ($original) {
            abort_unless((int)$original->school_id===(int)$school->id,404);
            if ($original->ended_at) $this->fail('Deze toewijzing is beëindigd. Voeg bewust een nieuwe toe of herstel ze.');
            $enrollment=StudentSubjectEnrollment::where('school_id',$school->id)->findOrFail($original->student_subject_enrollment_id);
            $year=StudentSchoolYear::where('school_id',$school->id)->findOrFail($enrollment->student_school_year_id);
        } else {
            $year=StudentSchoolYear::where('school_id',$school->id)->findOrFail($data['student_school_year_id']);
        }
        Student::where('school_id',$school->id)->where('is_active',true)->findOrFail($year->student_id);
        if ($year->status!=='enrolled') $this->fail('Het schooljaar is afgesloten.');
        $subject=EducationSubject::where('school_id',$school->id)->where('is_active',true)->findOrFail($data['subject_id']);
        EducationDomain::where('school_id',$school->id)->where('is_active',true)->findOrFail($subject->education_domain_id);
        SchoolLocation::where('school_id',$school->id)->where('is_active',true)->findOrFail($data['location_id']);
        abort_unless($school->users()->where('users.id',$data['teacher_id'])->where('users.is_active',true)
            ->wherePivot('is_active',true)->wherePivotNull('dko3_hidden_at')->exists(),404);
        $grade=strtoupper($data['grade_code']);
        [$part,$number]=explode('.',$grade);
        $config=EducationDomainGrade::where('school_id',$school->id)->where('education_domain_id',$subject->education_domain_id)
            ->where('grade_code',$part)->where('is_active',true)->first();
        if (!$config || (int)$number>max((int)$config->years_youth,(int)$config->years_adult)) {
            $this->fail('Deze graadcode is niet voorzien in het actieve domein. Controleer Graden en leerjaren.');
        }
        $enrollment=StudentSubjectEnrollment::firstOrCreate(['student_school_year_id'=>$year->id,'education_subject_id'=>$subject->id],
            ['school_id'=>$school->id,'grade'=>$grade,'study_year'=>$grade,'is_active'=>true]);
        if ((int)$enrollment->school_id!==(int)$school->id || !$enrollment->is_active) $this->fail('De vakinschrijving is inactief. Controleer het leerlingendossier.');
        $identity=['student_subject_enrollment_id'=>$enrollment->id,'teacher_user_id'=>$data['teacher_id'],
            'school_location_id'=>$data['location_id'],'grade_code'=>$grade];
        $target=StudentSubjectAssignment::where('school_id',$school->id)->where($identity)->first();
        if ($target && $original && $target->id===$original->id) return $original;
        if ($target && !$target->ended_at) $this->fail('Deze vaktoewijzing bestaat al.');
        if ($target && empty($data['restore_ended'])) $this->fail('Deze combinatie is eerder beëindigd. Bevestig uitdrukkelijk het herstel.');
        $domain=StudentDomainEnrollment::firstOrCreate(['student_school_year_id'=>$year->id,'education_domain_id'=>$subject->education_domain_id],
            ['school_id'=>$school->id,'is_active'=>true]);
        if (!$domain->is_active) $this->fail('De domeininschrijving is inactief. Controleer het leerlingendossier.');
        if ($target) {
            $target->update(['ended_at'=>null,'manually_managed'=>true]);
            $this->event($school,$target,'restored',$original?->id);
        } else {
            $target=StudentSubjectAssignment::create($identity+['school_id'=>$school->id,'manually_managed'=>true]);
            $this->event($school,$target,$original?'replacement':'created',$original?->id);
        }
        if ($original) $this->end($school,$original,$target->id);
        return $target;
    }
}
