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

    public function test_manual_replacement_retains_old_tuple_and_import_protects_it(): void
    {
        $a=$this->fixture('VAK-D');
        \App\Models\EducationDomainGrade::create(['school_id'=>$a['school']->id,'education_domain_id'=>$a['domain']->id,'grade_code'=>'2','label'=>'2e graad','years_youth'=>4,'is_active'=>true]);
        $newTeacher=User::factory()->create(['first_name'=>'Jo','last_name'=>'Nieuwe docent','is_active'=>true]);
        $a['school']->users()->attach($newTeacher->id,['role'=>'teacher','is_active'=>true]);
        $this->actingAs($a['admin'])->withSession(['active_school_id'=>$a['school']->id]);
        $this->get(route('school.assignments.create'))->assertOk()->assertSee('Vaktoewijzing toevoegen');
        $this->get(route('school.assignments.edit',['assignment'=>$a['assignment']->id]))->assertOk()->assertSee('Wijzigingshistoriek');
        $this->put(route('school.assignments.update',['assignment'=>$a['assignment']->id]),[
            'subject_id'=>$a['subject']->id,'teacher_id'=>$newTeacher->id,'location_id'=>$a['location']->id,'grade_code'=>'2.1','confirm'=>'1',
        ])->assertSessionHasNoErrors()->assertRedirect(route('school.assignments.index'));
        $old=$a['assignment']->fresh();
        $this->assertNotNull($old->ended_at);
        $this->assertSame($a['teacher']->id,$old->teacher_user_id);
        $new=StudentSubjectAssignment::where('school_id',$a['school']->id)->whereNull('ended_at')->firstOrFail();
        $this->assertSame($newTeacher->id,$new->teacher_user_id);
        $this->assertDatabaseCount('student_subject_assignment_events',2);
        $this->get(route('school.assignments.index'))->assertOk()->assertSee('Nieuwe docent')->assertDontSee('Herstellen');
        $this->get(route('school.assignments.index',['status'=>'ended']))->assertOk()->assertSee('Docent VAK-D')->assertSee('Herstellen');
        $wizard=app(\App\Support\Dko3SubjectImportWizard::class);
        $rows=[['source_line'=>2,'student_id'=>$a['student']->id,'subject_id'=>$a['subject']->id,'domain_id'=>$a['domain']->id,
            'teacher_id'=>$a['teacher']->id,'location_id'=>$a['location']->id,'grade_code'=>'2.1','grade_year_id'=>null]];
        $plan=$wizard->plan($a['school'],'2026-2027',$rows);
        $this->assertSame([2],$plan['protectedRows']);
        $this->assertSame(1,$plan['counts']['ended_skipped']);
        $this->assertSame(0,$plan['counts']['assignments']);
        $rows[0]['grade_code']='2.2';
        $plan=$wizard->plan($a['school'],'2026-2027',$rows);
        $this->assertSame([2],$plan['manualConflicts']);
        $this->assertSame('conflict',$plan['rowStates'][2]);
        $this->post(route('school.assignments.bulk'),['assignment_ids'=>[$new->id],'action'=>'end','confirm'=>'1'])->assertSessionHasNoErrors();
        $this->assertNotNull($new->fresh()->ended_at);
        $this->post(route('school.assignments.store'),['student_school_year_id'=>$a['year']->id,'subject_id'=>$a['subject']->id,
            'teacher_id'=>$newTeacher->id,'location_id'=>$a['location']->id,'grade_code'=>'2.1','confirm'=>'1'])->assertSessionHasErrors('assignment');
        $this->post(route('school.assignments.store'),['student_school_year_id'=>$a['year']->id,'subject_id'=>$a['subject']->id,
            'teacher_id'=>$newTeacher->id,'location_id'=>$a['location']->id,'grade_code'=>'2.1','restore_ended'=>'1','confirm'=>'1'])->assertSessionHasNoErrors();
        $this->assertNull($new->fresh()->ended_at);
        $this->assertDatabaseCount('student_subject_assignments',2);
    }

    public function test_bulk_rejects_foreign_ids_and_rolls_back_invalid_changes(): void
    {
        $a=$this->fixture('VAK-E');$b=$this->fixture('VAK-F');
        $this->actingAs($a['admin'])->withSession(['active_school_id'=>$a['school']->id]);
        $this->get(route('school.assignments.edit',['assignment'=>$b['assignment']->id]))->assertNotFound();
        $this->post(route('school.assignments.bulk'),['assignment_ids'=>[$a['assignment']->id,$b['assignment']->id],
            'action'=>'end','confirm'=>'1'])->assertNotFound();
        $this->assertNull($a['assignment']->fresh()->ended_at);
        $this->assertNull($b['assignment']->fresh()->ended_at);
        $this->actingAs($a['teacher'])->withSession(['active_school_id'=>$a['school']->id]);
        $this->post(route('school.assignments.bulk'),['assignment_ids'=>[$a['assignment']->id],'action'=>'end','confirm'=>'1'])->assertForbidden();
    }

    public function test_subject_catalog_shows_only_current_school_year_locations(): void
    {
        $a=$this->fixture('VAK-G');$b=$this->fixture('VAK-H');
        $extra=SchoolLocation::create(['school_id'=>$a['school']->id,'name'=>'Extra lesvestiging','is_active'=>true]);
        $extraTeacher=User::factory()->create(['first_name'=>'Lina','last_name'=>'Extra docent','is_active'=>true]);
        $a['school']->users()->attach($extraTeacher->id,['role'=>'teacher','is_active'=>true]);

        $ended=SchoolLocation::create(['school_id'=>$a['school']->id,'name'=>'Historische lesvestiging','is_active'=>true]);
        foreach ([$extra,$ended] as $location) {
            StudentSubjectAssignment::create([
                'school_id'=>$a['school']->id,'student_subject_enrollment_id'=>$a['assignment']->student_subject_enrollment_id,
                'teacher_user_id'=>$extraTeacher->id,'school_location_id'=>$location->id,'grade_code'=>'2.1',
                'ended_at'=>$location->id===$ended->id?now():null,
            ]);
        }
        $this->actingAs($a['admin'])->withSession(['active_school_id'=>$a['school']->id]);
        $this->get(route('school.education.index',['view'=>'subjects']))->assertOk()->assertSee('Vestigingsplaatsen')
            ->assertSee('Vestiging VAK-G')->assertSee('Extra lesvestiging')
            ->assertDontSee('Historische lesvestiging')->assertDontSee('Vestiging VAK-H');
        $this->get(route('school.education.index',['view'=>'subjects','location_id'=>$extra->id,'teacher_id'=>$extraTeacher->id]))
            ->assertOk()->assertSee('2 vestigingen')->assertSee('2 leerkrachten')->assertSee('Extra docent')
            ->assertSee(route('school.assignments.index',['subject_id'=>$a['subject']->id,'school_year'=>'2026-2027','status'=>'active','location_id'=>$extra->id,'teacher_id'=>$extraTeacher->id]));
        $this->get(route('school.education.index',['view'=>'subjects','location_id'=>$extra->id,'teacher_id'=>$a['teacher']->id]))
            ->assertOk()->assertSee('0 vakken gevonden');
        $this->get(route('school.education.index',['view'=>'subjects','teacher_id'=>$b['teacher']->id]))->assertNotFound();
        $this->get(route('school.education.index',['view'=>'subjects','location_id'=>$b['location']->id]))->assertNotFound();
        $this->get(route('school.education.index',['view'=>'subjects','school_year'=>'2025-2026']))
            ->assertOk()->assertSee('Nog niet gekend')->assertDontSee('Extra docent');
        $platform=User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);
        $this->actingAs($platform)->get(route('platform.education.index',['school_id'=>$a['school']->id,'view'=>'subjects']))
            ->assertOk()->assertSee('Extra docent')->assertSee('2 vestigingen')->assertDontSee('Vestiging VAK-H');
        $this->actingAs($a['teacher'])->withSession(['active_school_id'=>$a['school']->id])
            ->get(route('school.education.index',['view'=>'subjects']))->assertOk()->assertSee('Extra docent')
            ->assertDontSee(route('school.assignments.index',['subject_id'=>$a['subject']->id,'school_year'=>'2026-2027','status'=>'active']));

    }
}
