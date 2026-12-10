<?php

namespace Tests\Feature;

use App\Models\EducationDomain;
use App\Models\EducationSubject;
use App\Models\School;
use App\Models\User;
use App\Support\SchoolRoleCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EducationCatalogTest extends TestCase
{
    use RefreshDatabase;

    private function school(string $code): School
    {
        $school = School::create([
            'name' => 'Academie '.$code, 'code' => $code,
            'slug' => strtolower($code), 'country_code' => 'BE',
            'is_active' => true,
        ]);
        SchoolRoleCatalog::ensureFor($school);
        return $school;
    }

    private function member(School $school, string $role): User
    {
        $user = User::factory()->create(['is_active'=>true,'is_platform_admin'=>false]);
        $user->schools()->attach($school->id,['role'=>$role,'is_active'=>true]);
        return $user;
    }

    public function test_school_admin_can_add_domain_and_subject_only_to_own_school(): void
    {
        $a = $this->school('ART-A');
        $b = $this->school('ART-B');
        $admin = $this->member($a,'school_admin');

        $this->actingAs($admin)->withSession(['active_school_id'=>$a->id]);
        $this->get(route('school.education.index'))->assertOk()->assertSee('Domeinen en vakken');

        $this->post(route('school.education.domains.store'), [
            'name'=>'Muziek', 'code'=>'MUZ',
        ])->assertRedirect(route('school.education.index', ['view'=>'domains']).'#ed-domains')->assertSessionHasNoErrors();
        $domain = EducationDomain::where('school_id',$a->id)->firstOrFail();

        $this->post(route('school.education.subjects.store'), [
            'education_domain_id'=>$domain->id,
            'name'=>'Instrument: klassiek', 'discipline'=>'Piano',
        ])->assertRedirect(route('school.education.index', ['view'=>'subjects']).'#ed-subjects')->assertSessionHasNoErrors();

        $this->assertDatabaseHas('education_subjects',[
            'school_id'=>$a->id, 'education_domain_id'=>$domain->id,
            'name'=>'Instrument: klassiek','discipline'=>'Piano',
        ]);
        $this->assertDatabaseHas('education_subjects', [
            'school_id' => $a->id, 'evaluation_type' => 'icj',
            'discipline' => 'Piano',
        ]);
        $this->post(route('school.education.subjects.store'), [
            'education_domain_id' => $domain->id, 'name' => 'Groepsmusiceren',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('education_subjects', [
            'school_id' => $a->id, 'name' => 'Groepsmusiceren',
            'evaluation_type' => 'kcj',
        ]);
        $this->assertDatabaseCount('education_domains', 1);
        $this->assertDatabaseMissing('education_domains', ['school_id'=>$b->id]);
    }

    public function test_teacher_cannot_change_catalog_and_cross_school_ids_are_rejected(): void
    {
        $a = $this->school('CAS-A');
        $b = $this->school('CAS-B');
        $admin = $this->member($a,'school_admin');
        $teacher = $this->member($a,'teacher');
        $foreign = EducationDomain::create(['school_id'=>$b->id,'name'=>'Dans','is_active'=>true]);

        $this->actingAs($teacher)->withSession(['active_school_id'=>$a->id])
            ->post(route('school.education.domains.store'), ['name'=>'Verboden'])
            ->assertForbidden();

        $this->actingAs($admin)->withSession(['active_school_id'=>$a->id])
            ->put(route('school.education.domains.update', $foreign), [
                'name'=>'Andere naam','is_active'=>'0',
            ])->assertNotFound();
        $this->post(route('school.education.subjects.store'), [
            'education_domain_id'=>$foreign->id,'name'=>'Niets',
        ])->assertNotFound();
        $this->assertSame('Dans', $foreign->fresh()->name);
    }

    public function test_platform_admin_must_select_school_and_cannot_mix_domains(): void
    {
        $a = $this->school('PL-A');
        $b = $this->school('PL-B');
        $admin = User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);
        $foreign = EducationDomain::create(['school_id'=>$b->id,'name'=>'Woordkunst-drama','is_active'=>true]);

        $this->actingAs($admin)->get(route('platform.education.index',['school_id'=>$a->id]))
            ->assertOk()->assertSee('Domeinen en vakken');
        $this->post(route('platform.education.subjects.store',['school_id'=>$a->id]), [
            'education_domain_id'=>$foreign->id,'name'=>'Voordracht',
        ])->assertNotFound();
        $this->assertDatabaseCount('education_subjects', 0);
    }
    public function test_active_academies_are_listed_before_inactive_academies(): void
    {
        $inactive = $this->school('AAA-INACTIVE');
        $inactive->update(['is_active' => false]);
        $active = $this->school('ZZZ-ACTIVE');
        $admin = User::factory()->create(['is_active' => true, 'is_platform_admin' => true]);

        $this->actingAs($admin)->get(route('platform.education.index', [
            'school_id' => $active->id,
        ]))->assertOk()
            ->assertSeeInOrder([$active->name, $inactive->name.' (inactief)']);
    }


    public function test_subject_code_is_hidden_but_preserved_when_editing(): void
    {
        $school=$this->school('CODE-A');
        $admin=$this->member($school,'school_admin');
        $domain=EducationDomain::create(['school_id'=>$school->id,'name'=>'Muziek','is_active'=>true]);
        $subject=EducationSubject::create(['school_id'=>$school->id,'education_domain_id'=>$domain->id,'name'=>'Piano',
            'code'=>'EXISTING-CODE-123','evaluation_type'=>'icj','is_active'=>true]);
        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id]);
        $this->get(route('school.education.index',['view'=>'subjects']))->assertOk()
            ->assertSee('Piano')->assertDontSee('DKO3-code')->assertDontSee('EXISTING-CODE-123')
            ->assertSee('Vak verwijderen');
        $this->put(route('school.education.subjects.update',['subject'=>$subject->id]),[
            'name'=>'Piano aangepast','education_domain_id'=>$domain->id,'evaluation_type'=>'icj','is_active'=>'1',
        ])->assertSessionHasNoErrors();
        $this->assertSame('EXISTING-CODE-123',$subject->fresh()->code);
    }

    public function test_subject_metadata_is_searchable_and_filterable_within_school(): void
    {
        $school=$this->school('META-CAT');
        $other=$this->school('META-OTHER');
        $admin=$this->member($school,'school_admin');
        $domain=EducationDomain::create(['school_id'=>$school->id,'name'=>'Muziek','is_active'=>true]);
        $foreignDomain=EducationDomain::create(['school_id'=>$other->id,'name'=>'Muziek','is_active'=>true]);
        $subject=EducationSubject::create(['school_id'=>$school->id,'education_domain_id'=>$domain->id,'name'=>'BP orgel','is_active'=>true,'evaluation_type'=>'kcj','dko3_subject_code'=>'000100','dko3_official_name'=>'Begeleidingspraktijk: klassiek: orgel','subject_category'=>'Begeleidingspraktijk','music_style'=>'Klassiek','instrument_name'=>'orgel']);
        EducationSubject::create(['school_id'=>$other->id,'education_domain_id'=>$foreignDomain->id,'name'=>'Niet mijn vak','is_active'=>true,'subject_category'=>'Begeleidingspraktijk','music_style'=>'Klassiek']);
        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id]);
        $this->get(route('school.education.index',['q'=>'Begeleidingspraktijk','music_style'=>'Klassiek','instrument_name'=>'orgel']))->assertOk()->assertSee('BP orgel')->assertSee('Begeleidingspraktijk: klassiek: orgel')->assertSee('ec-source-dialog',false)->assertSee('Vakgegevens')->assertDontSee('Niet mijn vak');
        $this->put(route('school.education.subjects.update',['subject'=>$subject->id]),['name'=>'BP orgel','education_domain_id'=>$domain->id,'is_active'=>1,'music_style'=>'Klassiek aangepast'])->assertSessionHasNoErrors();
        $this->assertSame('Klassiek aangepast',$subject->fresh()->music_style);
        $this->assertSame('000100',$subject->fresh()->dko3_subject_code);
    }

    public function test_subject_grade_years_can_be_configured_without_programs(): void
    {
        $school=$this->school('SY-A');$other=$this->school('SY-B');
        $admin=$this->member($school,'school_admin');$teacher=$this->member($school,'teacher');
        $domain=EducationDomain::create(['school_id'=>$school->id,'name'=>'Muziek','is_active'=>true]);
        \App\Models\EducationDomainGrade::create(['school_id'=>$school->id,'education_domain_id'=>$domain->id,'grade_code'=>'2','label'=>'Tweede graad','years_youth'=>4,'years_adult'=>3,'is_active'=>true]);
        $subject=EducationSubject::create(['school_id'=>$school->id,'education_domain_id'=>$domain->id,'name'=>'Piano','evaluation_type'=>'icj','is_active'=>true]);
        $foreignDomain=EducationDomain::create(['school_id'=>$other->id,'name'=>'Beeld','is_active'=>true]);
        $foreign=EducationSubject::create(['school_id'=>$other->id,'education_domain_id'=>$foreignDomain->id,'name'=>'Ander vak','evaluation_type'=>'kcj','is_active'=>true]);
        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id]);
        $this->get(route('school.education.programs',['section'=>'subject-years']))->assertOk()->assertSee('Leerjaren per vak')->assertSee('Piano')->assertDontSee('Ander vak');
        $url=route('school.education.subject-years.save',['subject'=>$subject->id]);
        $this->put($url,['codes'=>['2.1','2.3'],'confirm'=>'1'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('education_subject_grade_years',['school_id'=>$school->id,'education_subject_id'=>$subject->id,'grade_code'=>'2.3','is_active'=>true]);
        $this->put($url,['codes'=>['2.1'],'confirm'=>'1'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('education_subject_grade_years',['education_subject_id'=>$subject->id,'grade_code'=>'2.3','is_active'=>false]);
        $this->put($url,['codes'=>['2.5'],'confirm'=>'1'])->assertSessionHasErrors('codes');
        $this->put(route('school.education.subject-years.save',['subject'=>$foreign->id]),['codes'=>['2.1'],'confirm'=>'1'])->assertNotFound();
        $this->assertDatabaseCount('education_programs',0);
        $this->actingAs($teacher)->put($url,['codes'=>['2.2'],'confirm'=>'1'])->assertForbidden();
        $platform=User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);
        $this->actingAs($platform)->put(route('platform.education.subject-years.save',['subject'=>$subject->id,'school_id'=>$school->id]),['codes'=>['2.2'],'confirm'=>'1'])->assertSessionHasNoErrors();
        $this->put(route('platform.education.subject-years.save',['subject'=>$subject->id,'school_id'=>$other->id]),['codes'=>['2.2'],'confirm'=>'1'])->assertNotFound();
    }

    public function test_subject_year_matrix_only_updates_selected_cells_and_respects_school_scope(): void
    {
        $school=$this->school('MATRIX-A');$other=$this->school('MATRIX-B');
        $admin=$this->member($school,'school_admin');$teacher=$this->member($school,'teacher');
        $domain=EducationDomain::create(['school_id'=>$school->id,'name'=>'Muziek','is_active'=>true]);
        foreach(['2','3'] as $grade) \App\Models\EducationDomainGrade::create([
            'school_id'=>$school->id,'education_domain_id'=>$domain->id,'grade_code'=>$grade,
            'label'=>'Graad '.$grade,'years_youth'=>3,'years_adult'=>2,'is_active'=>true,
        ]);
        $piano=EducationSubject::create(['school_id'=>$school->id,'education_domain_id'=>$domain->id,'name'=>'Piano','evaluation_type'=>'icj','is_active'=>true]);
        $guitar=EducationSubject::create(['school_id'=>$school->id,'education_domain_id'=>$domain->id,'name'=>'Gitaar','evaluation_type'=>'icj','is_active'=>true]);
        $foreignDomain=EducationDomain::create(['school_id'=>$other->id,'name'=>'Beeld','is_active'=>true]);
        $foreign=EducationSubject::create(['school_id'=>$other->id,'education_domain_id'=>$foreignDomain->id,'name'=>'Ander vak','evaluation_type'=>'kcj','is_active'=>true]);
        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id]);
        $old=fn($subject,$codes)=>$this->put(route('school.education.subject-years.save',['subject'=>$subject->id]),['codes'=>$codes,'confirm'=>'1'])->assertSessionHasNoErrors();
        $old($piano,['2.1','3.1']);$old($guitar,['2.2']);
        $this->get(route('school.education.programs',['section'=>'subject-years']))
            ->assertOk()->assertSee('sy-matrix',false)->assertSee('Piano')->assertSee('Gitaar')->assertSee('2.3')->assertDontSee('Ander vak');
        $url=route('school.education.subject-years.matrix');
        $cell=fn($subject,$code,$before,$active)=>['subject_id'=>$subject->id,'code'=>$code,'before'=>$before,'active'=>$active];
        $payload=[$cell($piano,'2.1',true,false),$cell($guitar,'2.1',false,true)];
        $this->post($url,['changes'=>json_encode($payload),'matrix_domain'=>$domain->id,'matrix_grade'=>'2'])
            ->assertSessionHasNoErrors()->assertRedirect(route('school.education.programs',['section'=>'subject-years','matrix_domain'=>$domain->id,'matrix_grade'=>'2']).'#subject-years');
        $this->assertDatabaseHas('education_subject_grade_years',['education_subject_id'=>$piano->id,'grade_code'=>'2.1','is_active'=>false]);
        $this->assertDatabaseHas('education_subject_grade_years',['education_subject_id'=>$piano->id,'grade_code'=>'3.1','is_active'=>true]);
        $this->assertDatabaseHas('education_subject_grade_years',['education_subject_id'=>$guitar->id,'grade_code'=>'2.2','is_active'=>true]);
        $this->assertDatabaseHas('education_subject_grade_years',['education_subject_id'=>$guitar->id,'grade_code'=>'2.1','is_active'=>true]);
        $this->post($url,['changes'=>json_encode($payload)])->assertSessionHasNoErrors();
        $new=$cell($piano,'2.3',false,true);
        $this->post($url,['changes'=>json_encode([$new,$cell($guitar,'2.9',false,true)])])->assertSessionHasErrors('changes');
        $this->assertDatabaseMissing('education_subject_grade_years',['education_subject_id'=>$piano->id,'grade_code'=>'2.3']);
        $this->post($url,['changes'=>json_encode([$new,$new])])->assertSessionHasErrors('changes');
        $this->post($url,['changes'=>json_encode([$new,$cell($foreign,'2.1',false,true)])])->assertNotFound();
        $this->assertDatabaseMissing('education_subject_grade_years',['education_subject_id'=>$piano->id,'grade_code'=>'2.3']);
        $this->actingAs($teacher)->post($url,['changes'=>json_encode([$new])])->assertForbidden();
        $platform=User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);
        $this->actingAs($platform)->post(route('platform.education.subject-years.matrix'),['changes'=>json_encode([$new])])->assertSessionHasErrors('school_id');
        $this->post(route('platform.education.subject-years.matrix',['school_id'=>$other->id]),['changes'=>json_encode([$new])])->assertNotFound();
        $this->post(route('platform.education.subject-years.matrix',['school_id'=>$school->id]),['changes'=>json_encode([$new])])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('education_subject_grade_years',['education_subject_id'=>$piano->id,'grade_code'=>'2.3','is_active'=>true]);
    }
}
