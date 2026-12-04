<?php

namespace Tests\Feature;

use App\Models\{School,User,Student,SchoolLocation,EducationDomain,EducationSubject,StudentSchoolYear,StudentSubjectEnrollment,StudentSubjectAssignment};
use App\Support\SchoolRoleCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubjectAssignmentOverviewTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(string $code): array
    {
        $school=School::create(['name'=>'Academie '.$code,'slug'=>strtolower($code),'code'=>$code,'country_code'=>'BE','is_active'=>true]);
        SchoolRoleCatalog::ensureFor($school);
        $admin=User::factory()->create(['is_active'=>true,'is_platform_admin'=>false]);
        $teacher=User::factory()->create(['first_name'=>'Robin','last_name'=>'Docent '.$code,'is_active'=>true,'is_platform_admin'=>false]);
        $school->users()->attach($admin->id,['role'=>'school_admin','is_active'=>true]);
        $school->users()->attach($teacher->id,['role'=>'teacher','is_active'=>true]);
        $student=Student::create(['school_id'=>$school->id,'dko3_stamnummer'=>'0001','first_name'=>'Anna','last_name'=>'Leerling '.$code,'is_active'=>true]);
        $year=StudentSchoolYear::create(['school_id'=>$school->id,'student_id'=>$student->id,'school_year'=>'2026-2027','status'=>'enrolled']);
        $domain=EducationDomain::create(['school_id'=>$school->id,'name'=>'Muziek','is_active'=>true]);
        $subject=EducationSubject::create(['school_id'=>$school->id,'education_domain_id'=>$domain->id,'name'=>'Piano','evaluation_type'=>'icj','is_active'=>true]);
        $location=SchoolLocation::create(['school_id'=>$school->id,'name'=>'Vestiging '.$code,'is_active'=>true]);
        $enrollment=StudentSubjectEnrollment::create(['school_id'=>$school->id,'student_school_year_id'=>$year->id,'education_subject_id'=>$subject->id,'grade'=>'2.1','study_year'=>'2.1','is_active'=>true]);
        $assignment=StudentSubjectAssignment::create(['school_id'=>$school->id,'student_subject_enrollment_id'=>$enrollment->id,'teacher_user_id'=>$teacher->id,'school_location_id'=>$location->id,'grade_code'=>'2.1']);
        return compact('school','admin','teacher','student','year','domain','subject','location','assignment');
    }

    public function test_overview_and_export_are_filtered_and_academy_scoped(): void
    {
        $a=$this->fixture('VAK-A');$b=$this->fixture('VAK-B');
        $this->actingAs($a['admin'])->withSession(['active_school_id'=>$a['school']->id]);
        $url=route('school.assignments.index');
        $this->get($url)->assertOk()->assertSee('Leerling VAK-A')->assertDontSee('Leerling VAK-B');
        $this->get(route('school.assignments.index',['q'=>'no match']))->assertOk()->assertSee('Geen vaktoewijzingen gevonden');
        $this->get(route('school.assignments.index',['location_id'=>$b['location']->id]))->assertNotFound();
        $this->get(route('school.assignments.index',['teacher_id'=>$b['teacher']->id]))->assertNotFound();
        $response=$this->get(route('school.assignments.export',['type'=>'icj']))->assertOk();
        $csv=$response->streamedContent();
        $this->assertStringContainsString('Leerling VAK-A',$csv);
        $this->assertStringNotContainsString('Leerling VAK-B',$csv);
        $this->actingAs($a['teacher'])->withSession(['active_school_id'=>$a['school']->id])->get($url)->assertForbidden();
        $this->get(route('school.assignments.export'))->assertForbidden();
        $platform=User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);
        $this->actingAs($platform)->get(route('platform.assignments.index',['school_id'=>$b['school']->id]))->assertOk()->assertSee('Leerling VAK-B')->assertDontSee('Leerling VAK-A');
    }

    public function test_inactive_relations_remain_visible_for_review(): void
    {
        $a=$this->fixture('VAK-C');
        $a['student']->update(['is_active'=>false]);
        $this->actingAs($a['admin'])->withSession(['active_school_id'=>$a['school']->id]);
        $this->get(route('school.assignments.index',['status'=>'attention']))->assertOk()->assertSee('Leerling VAK-C')->assertSee('Leerling inactief/verwijderd');
        $this->get(route('school.assignments.index',['status'=>'active']))->assertOk()->assertSee('Geen vaktoewijzingen gevonden');
    }
}
