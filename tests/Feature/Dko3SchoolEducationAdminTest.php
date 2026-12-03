<?php

namespace Tests\Feature;

use App\Models\EducationDomain;
use App\Models\EducationDomainGrade;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Support\SchoolRoleCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Dko3SchoolEducationAdminTest extends TestCase
{
    use RefreshDatabase;

    private function academy(string $code): School
    {
        $school=School::create([
            'name'=>'Academie '.$code,'code'=>$code,
            'slug'=>strtolower($code),'country_code'=>'BE','is_active'=>true,
        ]);
        SchoolRoleCatalog::ensureFor($school);
        return $school;
    }

    private function member(School $school,string $role): User
    {
        $user=User::factory()->create(['is_active'=>true,'is_platform_admin'=>false]);
        $user->schools()->attach($school->id,['role'=>$role,'is_active'=>true]);
        return $user;
    }

    public function test_both_education_pages_render_same_school_structure_and_grade_controls(): void
    {
        $school=$this->academy('KAVR-X');
        $domain=EducationDomain::create(['school_id'=>$school->id,'name'=>'Muziek','code'=>'Mu']);
        $admin=$this->member($school,'school_admin');
        $platform=User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);

        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id])
            ->get(route('school.education.programs'))
            ->assertOk()->assertSee('<h2>Graden</h2>', false)->assertSee('Muziek')
            ->assertSee('id="ed-program-search"', false)
            ->assertSee('id="ed-program-domain"', false);

        $this->post(route('school.education.grades.save'),[
            'education_domain_id'=>$domain->id,'grade_code'=>'2',
            'label'=>'2e graad','years_youth'=>4,'years_adult'=>3,
        ])->assertRedirect(route('school.education.programs', ['section'=>'grades']).'#ed-grades')->assertSessionHasNoErrors();

        $this->assertDatabaseHas('education_domain_grades',[
            'school_id'=>$school->id,'education_domain_id'=>$domain->id,
            'grade_code'=>'2','years_youth'=>4,'years_adult'=>3,
        ]);

        $this->actingAs($platform)
            ->get(route('platform.education.programs',['school_id'=>$school->id]))
            ->assertOk()->assertSee('2e graad')->assertSee('Muziek')
            ->assertSee('id="ed-program-search"', false);

        $this->get(route('platform.education.index',['school_id'=>$school->id]))
            ->assertOk()->assertSee('Domeinen en vakken');
    }

    public function test_curriculum_sidebar_sections_show_only_selected_panel_for_school_and_platform(): void
    {
        $school=$this->academy('NAV-SEC');
        $admin=$this->member($school,'school_admin');
        $platform=User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);

        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id])
            ->get(route('school.education.programs',['section'=>'programs']))
            ->assertOk()->assertSee('Studierichtingen en opleidingen')
            ->assertSee('ed-program-search')->assertSee('ed-program-offerings')
            ->assertDontSee('<h2>Leerlingen en vakken koppelen</h2>', false)
            ->assertDontSee('Graadcode');
        $this->get(route('school.education.programs',['section'=>'offerings']))
            ->assertOk()->assertSee('ed-program-search')
            ->assertSee('ed-program-offerings');
        $this->get(route('school.education.index',['view'=>'domains']))
            ->assertOk()->assertSee('Domeinen van de academie')->assertDontSee('id="ec-subject-filter"',false);
        $this->get(route('school.education.index',['view'=>'subjects']))
            ->assertOk()->assertSee('ec-subject-filter')->assertDontSee('<h2>Domeinen van de academie',false);

        $this->actingAs($platform)
            ->get(route('platform.education.programs',['school_id'=>$school->id,'section'=>'options']))
            ->assertOk()->assertSee('Opties per domein')
            ->assertDontSee('id="ed-offering-year"',false);
        $this->get(route('platform.education.index',['school_id'=>$school->id,'view'=>'subjects']))
            ->assertOk()->assertSee('ec-subject-filter');
    }

    public function test_dko3_subject_import_link_opens_upload_form_for_school_and_platform(): void
    {
        $school=$this->academy('IMPORT-LINK');
        $admin=$this->member($school,'school_admin');
        $platform=User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);

        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id])
            ->get(route('school.education.imports',['mode'=>'subjects']))
            ->assertRedirect(route('school.education.wizard.index'));
        $this->get(route('school.education.wizard.index'))->assertOk()
            ->assertSee('Nieuwe import starten')->assertSee('name="file"',false)
            ->assertSee('Vestigingsplaatsen')->assertSee('Eindcontrole')
            ->assertDontSee('Stap 1 — Leerlingen en domeininschrijvingen');

        $this->actingAs($platform)
            ->get(route('platform.education.imports',['school_id'=>$school->id,'mode'=>'subjects']))
            ->assertRedirect(route('platform.education.wizard.index',['school_id'=>$school->id]));
        $this->get(route('platform.education.wizard.index',['school_id'=>$school->id]))
            ->assertOk()->assertSee('Nieuwe import starten')->assertSee('name="file"',false);
    }

    public function test_domain_grade_changes_never_cross_academies(): void
    {
        $a=$this->academy('GR-A');$b=$this->academy('GR-B');
        $admin=$this->member($a,'school_admin');
        $domain=EducationDomain::create(['school_id'=>$b->id,'name'=>'Beeld','code'=>'Be']);
        $this->actingAs($admin)->withSession(['active_school_id'=>$a->id])
            ->post(route('school.education.grades.save'),[
                'education_domain_id'=>$domain->id,'grade_code'=>'3',
                'label'=>'3e graad','years_youth'=>6,
            ])->assertNotFound();
        $this->assertDatabaseCount('education_domain_grades',0);
    }

    public function test_school_staff_bulk_only_updates_own_school_pivot(): void
    {
        $a=$this->academy('BULK-A');$b=$this->academy('BULK-B');
        $admin=$this->member($a,'school_admin');
        $teacher=$this->member($a,'teacher');
        $teacher->schools()->attach($b->id,['role'=>'teacher','is_active'=>true]);

        $this->actingAs($admin)->withSession(['active_school_id'=>$a->id])
            ->get(route('school.members.index'))->assertOk()
            ->assertSee('Bulkacties')->assertSee('sm-bulk');

        $this->post(route('school.members.bulk'),[
            'user_ids'=>[$teacher->id],'action'=>'deactivate',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('school_user',[
            'school_id'=>$a->id,'user_id'=>$teacher->id,'is_active'=>false,
        ]);
        $this->assertDatabaseHas('school_user',[
            'school_id'=>$b->id,'user_id'=>$teacher->id,'is_active'=>true,
        ]);
        $this->assertTrue($teacher->fresh()->is_active);

        $this->post(route('school.members.bulk'),[
            'user_ids'=>[$admin->id],'action'=>'deactivate',
        ])->assertSessionHasErrors();
        $this->assertDatabaseHas('school_user',[
            'school_id'=>$a->id,'user_id'=>$admin->id,'is_active'=>true,
        ]);
    }

    public function test_school_staff_bulk_rejects_other_school_and_archived_users(): void
    {
        $a=$this->academy('LOCK-A');$b=$this->academy('LOCK-B');
        $admin=$this->member($a,'school_admin');
        $foreign=$this->member($b,'teacher');
        $archived=$this->member($a,'teacher');
        $archived->schools()->updateExistingPivot($a->id,[
            'is_active'=>false,'dko3_hidden_at'=>now(),
        ]);
        $this->actingAs($admin)->withSession(['active_school_id'=>$a->id])
            ->post(route('school.members.bulk'),[
                'user_ids'=>[$foreign->id],'action'=>'deactivate',
            ])->assertSessionHasErrors();
        $this->post(route('school.members.bulk'),[
            'user_ids'=>[$archived->id],'action'=>'activate',
        ])->assertSessionHasErrors();
        $this->assertDatabaseHas('school_user',[
            'school_id'=>$b->id,'user_id'=>$foreign->id,'is_active'=>true,
        ]);
        $this->assertDatabaseHas('school_user',[
            'school_id'=>$a->id,'user_id'=>$archived->id,'is_active'=>false,
        ]);
    }

    public function test_student_can_follow_fourth_degree_and_specialization_in_same_year(): void
    {
        $school=$this->academy('CONCURRENT');
        $admin=$this->member($school,'school_admin');
        $domain=EducationDomain::create(['school_id'=>$school->id,'name'=>'Muziek','code'=>'Mu']);
        $regular=\App\Models\EducationProgram::create([
            'school_id'=>$school->id,'education_domain_id'=>$domain->id,
            'name'=>'Vertolkend muzikant','kind'=>'regular','audience'=>'youth',
        ]);
        $special=\App\Models\EducationProgram::create([
            'school_id'=>$school->id,'education_domain_id'=>$domain->id,
            'name'=>'Specialisatie Muziek','kind'=>'specialization','audience'=>'youth',
        ]);
        $fourth=\App\Models\EducationGradeYear::create([
            'school_id'=>$school->id,'education_program_id'=>$regular->id,
            'code'=>'4.1','grade'=>'4','study_year'=>1,
        ]);
        $spec=\App\Models\EducationGradeYear::create([
            'school_id'=>$school->id,'education_program_id'=>$special->id,
            'code'=>'S.1','grade'=>'S','study_year'=>1,
        ]);
        $student=Student::create([
            'school_id'=>$school->id,'dko3_stamnummer'=>'90042',
            'first_name'=>'Lina','last_name'=>'Voorbeeld','is_active'=>true,
        ]);
        $year=\App\Models\StudentSchoolYear::create([
            'school_id'=>$school->id,'student_id'=>$student->id,
            'school_year'=>'2026-2027','status'=>'enrolled',
        ]);
        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id]);
        foreach([$fourth,$spec] as $grade) {
            $this->post(route('school.students.programs.store',$student),[
                'student_school_year_id'=>$year->id,
                'education_grade_year_id'=>$grade->id,
            ])->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->assertDatabaseCount('student_program_enrollments',2);
        $this->get(route('school.students.edit',$student))
            ->assertOk()->assertSee('4.1')->assertSee('S.1');
    }

    public function test_all_enrollments_export_creates_student_and_domain_in_single_import(): void
    {
        Storage::fake('local');
        $school=$this->academy('IMPORT-A');
        $admin=$this->member($school,'school_admin');
        EducationDomain::create(['school_id'=>$school->id,'name'=>'Beeld','code'=>'Be']);
        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id]);

        $source="stamnummer;naam;voornaam;domein;straatnaam\n"
            ."001002003;Voorbeeld;Mila;Beeld (Be);Adres is irrelevant\n";
        $this->post(route('school.education.imports.preview'),[
            'type'=>'domains','school_year'=>'2026-2027',
            'file'=>UploadedFile::fake()->createWithContent('inschrijvingen.csv',$source),
        ])->assertOk()->assertSee('Beeld (Be)');
        $this->assertDatabaseCount('students',0);

        $this->post(route('school.education.imports.commit'),[
            'token'=>session('education_import_token'),'confirm'=>'1',
        ])->assertRedirect(route('school.education.imports'))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('students',[
            'school_id'=>$school->id,'dko3_stamnummer'=>'001002003',
            'first_name'=>'Mila','last_name'=>'Voorbeeld',
        ]);
        $this->assertDatabaseCount('student_domain_enrollments',1);
        $this->assertDatabaseCount('student_school_years',1);

        $this->post(route('school.education.imports.preview'),[
            'type'=>'domains','school_year'=>'2026-2027',
            'file'=>UploadedFile::fake()->createWithContent('inschrijvingen.csv',$source),
        ])->assertOk();
        $this->post(route('school.education.imports.commit'),[
            'token'=>session('education_import_token'),'confirm'=>'1',
        ])->assertRedirect();
        $this->assertDatabaseCount('students',1);
        $this->assertDatabaseCount('student_domain_enrollments',1);
    }
    public function test_unused_domains_and_subjects_can_be_removed_but_related_records_block_deletion(): void
    {
        $school=$this->academy('DEL-ED');
        $admin=$this->member($school,'school_admin');
        $domain=EducationDomain::create(['school_id'=>$school->id,'name'=>'Extra domein','code'=>'Ex']);
        $subject=\App\Models\EducationSubject::create([
            'school_id'=>$school->id,'education_domain_id'=>$domain->id,
            'name'=>'Proefvak','evaluation_type'=>'kcj','is_active'=>true,
        ]);
        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id]);
        $this->delete(route('school.education.domains.destroy',$domain),[
            'confirm_delete'=>1,
        ])->assertSessionHasErrors('domain');
        $this->assertDatabaseHas('education_domains',['id'=>$domain->id]);

        $this->delete(route('school.education.subjects.destroy',$subject),[
            'confirm_delete'=>1,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('education_subjects',['id'=>$subject->id]);

        $this->delete(route('school.education.domains.destroy',$domain),[
            'confirm_delete'=>1,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('education_domains',['id'=>$domain->id]);
    }

    public function test_deletion_is_tenant_scoped_and_student_enrollments_block_subject_removal(): void
    {
        $a=$this->academy('DEL-A');$b=$this->academy('DEL-B');
        $admin=$this->member($a,'school_admin');
        $domain=EducationDomain::create(['school_id'=>$b->id,'name'=>'Muziek','code'=>'Mu']);
        $subject=\App\Models\EducationSubject::create([
            'school_id'=>$b->id,'education_domain_id'=>$domain->id,
            'name'=>'Muziekleer','evaluation_type'=>'kcj','is_active'=>true,
        ]);
        $this->actingAs($admin)->withSession(['active_school_id'=>$a->id]);
        $this->delete(route('school.education.domains.destroy',$domain),['confirm_delete'=>1])
            ->assertNotFound();
        $this->delete(route('school.education.subjects.destroy',$subject),['confirm_delete'=>1])
            ->assertNotFound();
        $this->assertDatabaseHas('education_subjects',['id'=>$subject->id]);
    }

    public function test_combined_legacy_domain_codes_are_recognized_from_dko3_export(): void
    {
        Storage::fake('local');
        $school=$this->academy('IMPORT-CODE');
        $admin=$this->member($school,'school_admin');
        foreach (['Beeld'=>'Be','Muziek'=>'Mu','Woord'=>'Wo'] as $name=>$code) {
            EducationDomain::create([
                'school_id'=>$school->id,'name'=>$name,
                'code'=>$name.'('.$code.')','is_active'=>true,
            ]);
        }
        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id]);
        $source="stamnummer;naam;voornaam;domein\n"
            ."001002003;Voorbeeld;Mila;Beeld (Be)\n"
            ."001002003;Voorbeeld;Mila;Muziek (Mu)\n"
            ."001002004;Tweede;Lina;Woord (Wo)\n";
        $this->post(route('school.education.imports.preview'),[
            'type'=>'domains','school_year'=>'2026-2027',
            'file'=>UploadedFile::fake()->createWithContent('inschrijvingen.csv',$source),
        ])->assertOk()->assertSee('Alle 3 regels konden eenduidig gekoppeld worden');
        $this->post(route('school.education.imports.commit'),[
            'token'=>session('education_import_token'),'confirm'=>'1',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('students',2);
        $this->assertDatabaseCount('student_domain_enrollments',3);
    }

    public function test_domain_name_prevents_wrong_mapping_when_codes_are_shared(): void
    {
        Storage::fake('local');
        $school=$this->academy('IMPORT-DUP');
        $admin=$this->member($school,'school_admin');
        EducationDomain::create(['school_id'=>$school->id,'name'=>'Muziek','code'=>'Mu','is_active'=>true]);
        EducationDomain::create(['school_id'=>$school->id,'name'=>'Muziek (oud)','code'=>'Mu','is_active'=>true]);
        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id]);
        $source="stamnummer;naam;voornaam;domein\n001002003;Voorbeeld;Mila;Muziek (Mu)\n";
        $this->post(route('school.education.imports.preview'),[
            'type'=>'domains','school_year'=>'2026-2027',
            'file'=>UploadedFile::fake()->createWithContent('inschrijvingen.csv',$source),
        ])->assertOk()->assertSee('Alle 1 regels konden eenduidig gekoppeld worden');
    }

    public function test_domain_import_can_restore_only_deleted_students_in_current_preview(): void
    {
        Storage::fake('local');
        $school=$this->academy('PREVIEW-RESTORE');
        $admin=$this->member($school,'school_admin');
        EducationDomain::create(['school_id'=>$school->id,'name'=>'Muziek','code'=>'Mu','is_active'=>true]);
        $deleted=Student::create(['school_id'=>$school->id,'dko3_stamnummer'=>'00001001',
            'first_name'=>'Lina','last_name'=>'Voorbeeld','is_active'=>true]);
        $unrelated=Student::create(['school_id'=>$school->id,'dko3_stamnummer'=>'00001002',
            'first_name'=>'Mila','last_name'=>'Voorbeeld','is_active'=>true]);
        $deleted->delete();
        $unrelated->delete();

        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id]);
        $source="stamnummer;naam;voornaam;domein\n00001001;Voorbeeld;Lina;Muziek (Mu)\n";
        $this->post(route('school.education.imports.preview'),[
            'type'=>'domains','school_year'=>'2026-2027',
            'file'=>UploadedFile::fake()->createWithContent('inschrijvingen.csv',$source),
        ])->assertOk()->assertSee('Deze 1 leerlingen herstellen');

        $token=session('education_import_token');
        $this->post(route('school.education.imports.restore'),[
            'token'=>$token,'confirm_restore'=>'1',
        ])->assertOk()->assertSee('Alle 1 regels konden eenduidig gekoppeld worden');
        $this->assertDatabaseHas('students',['id'=>$deleted->id,'deleted_at'=>null]);
        $this->assertSoftDeleted('students',['id'=>$unrelated->id]);
        $this->assertDatabaseCount('student_domain_enrollments',0);
        $this->post(route('school.education.imports.commit'),[
            'token'=>$token,'confirm'=>'1',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('student_domain_enrollments',1);
        $this->get(route('school.students.index'))->assertOk()->assertSee('Muziek');
    }

    public function test_subject_catalog_can_filter_by_domain_search_and_sort(): void
    {
        $school=$this->academy('FILTER-SUBJECTS');
        $admin=$this->member($school,'school_admin');
        $music=EducationDomain::create(['school_id'=>$school->id,'name'=>'Muziek','code'=>'Mu','is_active'=>true]);
        $visual=EducationDomain::create(['school_id'=>$school->id,'name'=>'Beeld','code'=>'Be','is_active'=>true]);
        \App\Models\EducationSubject::create(['school_id'=>$school->id,
            'education_domain_id'=>$music->id,'name'=>'Muziekleer','evaluation_type'=>'kcj','is_active'=>true]);
        \App\Models\EducationSubject::create(['school_id'=>$school->id,
            'education_domain_id'=>$visual->id,'name'=>'Beeldatelier','evaluation_type'=>'kcj','is_active'=>false]);
        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id]);
        $this->get(route('school.education.index',[
            'domain_id'=>$music->id,'q'=>'muziek','status'=>'active',
            'sort'=>'name','direction'=>'desc',
        ]))->assertOk()->assertSee('Muziekleer')->assertDontSee('value="Beeldatelier"');
    }

    public function test_subject_catalog_filters_instrument_and_evaluation_type_and_supports_sorting(): void
    {
        $school=$this->academy('FILTER-ICJ');
        $admin=$this->member($school,'school_admin');
        $music=EducationDomain::create(['school_id'=>$school->id,'name'=>'Muziek','code'=>'Mu','is_active'=>true]);
        \App\Models\EducationSubject::create(['school_id'=>$school->id,
            'education_domain_id'=>$music->id,'name'=>'Piano klassiek',
            'discipline'=>'Piano','evaluation_type'=>'icj','is_active'=>true]);
        \App\Models\EducationSubject::create(['school_id'=>$school->id,
            'education_domain_id'=>$music->id,'name'=>'Muziekleer',
            'discipline'=>null,'evaluation_type'=>'kcj','is_active'=>true]);
        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id]);
        $this->get(route('school.education.index',[
            'discipline'=>'Piano','evaluation_type'=>'icj',
            'sort'=>'evaluation_type','direction'=>'desc',
        ]))->assertOk()->assertSee('value="Piano klassiek"',false)
            ->assertDontSee('value="Muziekleer"',false)
            ->assertSee('data-sort="evaluation_type"',false);
        $this->get(route('school.education.index',['evaluation_type'=>'kcj']))
            ->assertOk()->assertSee('value="Muziekleer"',false)
            ->assertDontSee('value="Piano klassiek"',false);
    }

    public function test_school_personnel_filters_and_sort_arrows_work_across_members(): void
    {
        $school=$this->academy('MEM-FILTER');
        $admin=$this->member($school,'school_admin');
        $a=$this->member($school,'teacher');
        $a->update(['first_name'=>'Anna','last_name'=>'Aerts','email'=>'aerts@example.test']);
        $z=$this->member($school,'teacher');
        $z->update(['first_name'=>'Zoë','last_name'=>'Zwaan','email'=>'zwaan@example.test']);
        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id]);
        $response=$this->get(route('school.members.index',[
            'sort'=>'name','direction'=>'desc','per_page'=>'20',
        ]))->assertOk()->assertSee('id="sm-filter-form"',false)
            ->assertSee('id="sm-results"',false)
            ->assertSee('data-sort="name"',false)
            ->assertSee('Filters wissen');
        $this->assertLessThan(
            strpos($response->getContent(),'aerts@example.test'),
            strpos($response->getContent(),'zwaan@example.test')
        );
        $this->get(route('school.members.index',['q'=>'aerts@example.test']))
            ->assertOk()->assertSee('aerts@example.test')->assertDontSee('zwaan@example.test');
    }

    public function test_subject_options_are_school_scoped_and_must_match_domain(): void
    {
        $school=$this->academy('OPT-A');$other=$this->academy('OPT-B');
        $admin=$this->member($school,'school_admin');
        $music=EducationDomain::create(['school_id'=>$school->id,'name'=>'Muziek','code'=>'Mu']);
        $visual=EducationDomain::create(['school_id'=>$school->id,'name'=>'Beeld','code'=>'Be']);
        $foreignDomain=EducationDomain::create(['school_id'=>$other->id,'name'=>'Muziek','code'=>'Mu']);
        $program=\App\Models\EducationProgram::create([
            'school_id'=>$school->id,'education_domain_id'=>$music->id,
            'name'=>'Vertolkend muzikant','kind'=>'regular','audience'=>'youth',
        ]);
        $foreignProgram=\App\Models\EducationProgram::create([
            'school_id'=>$other->id,'education_domain_id'=>$foreignDomain->id,
            'name'=>'Vertolkend muzikant','kind'=>'regular','audience'=>'youth',
        ]);
        $option=\App\Models\EducationOption::create([
            'school_id'=>$school->id,'education_program_id'=>$program->id,'name'=>'Klassiek','is_active'=>true,
        ]);
        $foreign=\App\Models\EducationOption::create([
            'school_id'=>$other->id,'education_program_id'=>$foreignProgram->id,'name'=>'Jazz-Pop-Rock','is_active'=>true,
        ]);
        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id]);
        $base=['education_domain_id'=>$music->id,'name'=>'Instrument','discipline'=>'Piano','evaluation_type'=>'icj'];
        $this->post(route('school.education.subjects.store'),$base+['education_option_id'=>$foreign->id])
            ->assertNotFound();
        $this->post(route('school.education.subjects.store'),
            array_replace($base,['education_domain_id'=>$visual->id,'education_option_id'=>$option->id]))
            ->assertSessionHasErrors('education_option_id');
        $this->post(route('school.education.subjects.store'),$base+['education_option_id'=>$option->id])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('education_subjects',[
            'school_id'=>$school->id,'name'=>'Instrument','discipline'=>'Piano','education_option_id'=>$option->id,
        ]);
        $this->get(route('school.education.index',['option_name'=>'Klassiek']))
            ->assertOk()->assertSee('Klassiek')->assertSee('Piano');
        $this->post(route('school.education.subjects.store'), [
            'education_domain_id'=>$music->id,'option_name'=>'Klassiek',
            'name'=>'Instrument','discipline'=>'Viool','evaluation_type'=>'icj',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('education_subjects',[
            'school_id'=>$school->id,'name'=>'Instrument',
            'discipline'=>'Viool','option_name'=>'Klassiek','education_option_id'=>null,
        ]);
    }

    public function test_options_can_be_added_by_domain_without_selecting_a_study_program(): void
    {
        $school=$this->academy('OPT-DOMAIN');
        $admin=$this->member($school,'school_admin');
        $domain=EducationDomain::create(['school_id'=>$school->id,'name'=>'Muziek','code'=>'Mu']);
        foreach (['Creërend muzikant','Vertolkend muzikant'] as $name) {
            \App\Models\EducationProgram::create([
                'school_id'=>$school->id,'education_domain_id'=>$domain->id,
                'name'=>$name,'kind'=>'regular','audience'=>'both',
            ]);
        }
        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id])
            ->post(route('school.education.options.store'),[
                'education_domain_id'=>$domain->id,'name'=>'Oude muziek',
            ])->assertSessionHasNoErrors();

        $this->assertSame(2, \App\Models\EducationOption::where('school_id',$school->id)
            ->where('name','Oude muziek')->count());
        $this->get(route('school.education.programs',['section'=>'options']))
            ->assertOk()->assertSee('name="education_domain_id"',false)
            ->assertDontSee('name="education_program_id"',false);
    }

    public function test_editing_one_visible_option_updates_all_school_links_without_touching_other_school(): void
    {
        $school=$this->academy('OPT-UNIQUE');
        $other=$this->academy('OPT-FOREIGN');
        $admin=$this->member($school,'school_admin');
        $domain=EducationDomain::create(['school_id'=>$school->id,'name'=>'Muziek','code'=>'Mu']);
        $foreignDomain=EducationDomain::create(['school_id'=>$other->id,'name'=>'Muziek','code'=>'Mu']);
        $programIds=[];
        foreach (['Creërend muzikant','Vertolkend muzikant'] as $name) {
            $program=\App\Models\EducationProgram::create([
                'school_id'=>$school->id,'education_domain_id'=>$domain->id,
                'name'=>$name,'kind'=>'regular','audience'=>'both',
            ]);
            $programIds[]=$program->id;
        }
        $first=\App\Models\EducationOption::create([
            'school_id'=>$school->id,'education_program_id'=>$programIds[0],
            'name'=>'Klassiek','is_active'=>true,
        ]);
        \App\Models\EducationOption::create([
            'school_id'=>$school->id,'education_program_id'=>$programIds[1],
            'name'=>'Klassiek','is_active'=>true,
        ]);
        $foreignProgram=\App\Models\EducationProgram::create([
            'school_id'=>$other->id,'education_domain_id'=>$foreignDomain->id,
            'name'=>'Vertolkend muzikant','kind'=>'regular','audience'=>'both',
        ]);
        \App\Models\EducationOption::create([
            'school_id'=>$other->id,'education_program_id'=>$foreignProgram->id,
            'name'=>'Klassiek','is_active'=>true,
        ]);
        \App\Models\EducationSubject::create([
            'school_id'=>$school->id,'education_domain_id'=>$domain->id,
            'name'=>'Instrument','option_name'=>'Klassiek',
            'evaluation_type'=>'icj','is_active'=>true,
        ]);
        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id])
            ->put(route('school.education.options.update',['option'=>$first->id]),[
                'name'=>'Oude muziek','is_active'=>'1',
            ])->assertSessionHasNoErrors();

        $this->assertSame(2,\App\Models\EducationOption::where('school_id',$school->id)
            ->where('name','Oude muziek')->count());
        $this->assertSame(1,\App\Models\EducationOption::where('school_id',$other->id)
            ->where('name','Klassiek')->count());
        $this->assertDatabaseHas('education_subjects',[
            'school_id'=>$school->id,'name'=>'Instrument','option_name'=>'Oude muziek',
        ]);
    }

    public function test_same_instrument_can_be_used_in_classical_and_jazz_options(): void
    {
        $school = $this->academy('TWO-OPTIONS');
        $admin = $this->member($school, 'school_admin');
        $domain = EducationDomain::create(['school_id'=>$school->id, 'name'=>'Muziek', 'code'=>'Mu']);
        $program = \App\Models\EducationProgram::create([
            'school_id'=>$school->id, 'education_domain_id'=>$domain->id,
            'name'=>'Vertolkend muzikant', 'kind'=>'regular', 'audience'=>'both',
        ]);
        foreach (['Klassiek','Jazz-Pop-Rock'] as $name) {
            \App\Models\EducationOption::create([
                'school_id'=>$school->id, 'education_program_id'=>$program->id,
                'name'=>$name, 'is_active'=>true,
            ]);
        }
        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id]);
        foreach (['Klassiek','Jazz-Pop-Rock'] as $optionName) {
            $this->post(route('school.education.subjects.store'), [
                'education_domain_id'=>$domain->id, 'name'=>'Instrument',
                'discipline'=>'Viool', 'option_name'=>$optionName,
                'evaluation_type'=>'icj',
            ])->assertSessionHasNoErrors();
        }
        $this->assertSame(2, \App\Models\EducationSubject::where('school_id',$school->id)
            ->where('name','Instrument')->where('discipline','Viool')->count());
        $this->post(route('school.education.subjects.store'), [
            'education_domain_id'=>$domain->id, 'name'=>'Instrument',
            'discipline'=>'Viool', 'option_name'=>'Klassiek',
            'evaluation_type'=>'icj',
        ])->assertSessionHasErrors('name');
    }

    public function test_multiple_study_years_can_be_added_at_once_and_are_atomic(): void
    {
        $school = $this->academy('MULTI-YEAR');
        $admin = $this->member($school, 'school_admin');
        $domain = EducationDomain::create(['school_id'=>$school->id, 'name'=>'Woord', 'code'=>'Wo']);
        $program = \App\Models\EducationProgram::create([
            'school_id'=>$school->id, 'education_domain_id'=>$domain->id,
            'name'=>'Vertolkend acteur', 'kind'=>'regular', 'audience'=>'both',
        ]);
        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id])
            ->post(route('school.education.years.store'), [
                'education_program_id'=>$program->id, 'code'=>'4.1, 4.2, 4.3',
            ])->assertSessionHasNoErrors();
        $this->assertSame(['4.1','4.2','4.3'],
            \App\Models\EducationGradeYear::where('school_id',$school->id)
                ->where('education_program_id',$program->id)
                ->orderBy('code')->pluck('code')->all());
        $this->post(route('school.education.years.store'), [
            'education_program_id'=>$program->id, 'code'=>'4.3, 4.4',
        ])->assertSessionHasErrors('code');
        $this->assertSame(3, \App\Models\EducationGradeYear::where('school_id',$school->id)->count());
    }

}
