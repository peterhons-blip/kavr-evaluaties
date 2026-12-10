<?php

namespace Tests\Feature;

use App\Models\{School,SchoolLocation,User,Student,EducationDomain,EducationProgram,EducationDomainGrade,EducationGradeYear,EducationSubject,Dko3SubjectImportDraft,StudentSchoolYear,StudentDomainEnrollment,StudentProgramEnrollment,StudentSubjectEnrollment,StudentSubjectAssignment};
use App\Support\{SchoolRoleCatalog,Dko3SubjectImportWizard};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class Dko3SubjectImportWizardTest extends TestCase
{
    use RefreshDatabase;

    private function academy(string $code): School
    {
        $school=School::create(['name'=>'Academie '.$code,'slug'=>strtolower($code),'code'=>$code,'country_code'=>'BE','is_active'=>true]);
        SchoolRoleCatalog::ensureFor($school);
        return $school;
    }

    private function member(School $school,string $role,array $data=[]): User
    {
        $user=User::factory()->create($data+['is_active'=>true,'is_platform_admin'=>false]);
        $user->schools()->attach($school->id,['role'=>$role,'is_active'=>true]);
        return $user;
    }

    private function file(string $row="Test, Anna;Piano;2.1;Vestiging A;Docent, Robin"): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('allevakken.csv',"leerling;vak;graad;vestigingsplaats;leerkracht\n".$row."\n");
    }

    private function submit(Dko3SubjectImportDraft $draft,int $step,array $answers=[])
    {
        return $this->post(route('school.education.wizard.save',['draft'=>$draft->id]),[
            'step'=>$step,'revision'=>$draft->fresh()->revision,'answers'=>$answers,
        ])->assertSessionHasNoErrors();
    }

    private function confirmReviews(Dko3SubjectImportDraft $draft): void
    {
        foreach ([6,7] as $step) {
            $review=$this->get(route('school.education.wizard.show',['draft'=>$draft->id]))->assertOk();
            $this->post(route('school.education.wizard.save',['draft'=>$draft->id]),[
                'step'=>$step,'revision'=>$draft->fresh()->revision,'plan_hash'=>$review->viewData('plan')['hash'],'confirm_review'=>'1',
            ])->assertSessionHasNoErrors();
        }
        $this->assertSame(8,$draft->fresh()->stage);
    }

    private function wizardGroups(Dko3SubjectImportDraft $draft,School $school,int $step): array
    {
        $wizard=app(Dko3SubjectImportWizard::class);
        return $wizard->groups($step,$draft->fresh()->payload,$wizard->catalog($school),$draft->school_year);
    }

    public function test_import_history_is_school_scoped_and_contains_existing_audit_counts(): void
    {
        $school=$this->academy('HISTORY-A');$other=$this->academy('HISTORY-B');
        $admin=$this->member($school,'school_admin',['first_name'=>'Import','last_name'=>'Beheerder']);
        $colleague=$this->member($school,'school_admin',['first_name'=>'Andere','last_name'=>'Beheerder']);
        $foreign=$this->member($other,'school_admin',['first_name'=>'Buitenlandse','last_name'=>'Historiek']);
        $done=Dko3SubjectImportDraft::create(['school_id'=>$school->id,'user_id'=>$colleague->id,'school_year'=>'2026-2027','stage'=>8,'status'=>'committed','payload'=>null]);
        Dko3SubjectImportDraft::create(['school_id'=>$school->id,'user_id'=>$admin->id,'school_year'=>'2025-2026','stage'=>3,'status'=>'cancelled','payload'=>null]);
        Dko3SubjectImportDraft::create(['school_id'=>$other->id,'user_id'=>$foreign->id,'school_year'=>'2026-2027','stage'=>8,'status'=>'committed','payload'=>null]);
        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id]);
        \App\Support\AccessAudit::record('dko3.subject_wizard.committed',$school,null,['draft_id'=>$done->id,'school_year'=>'2026-2027','rows'=>1107,'new_assignments'=>321]);
        $page=$this->get(route('school.education.wizard.index'))->assertOk()->assertSee('Historiek DKO3-lessenimport')->assertSee('Andere Beheerder')->assertSee('Afgerond')->assertSee('Geannuleerd')->assertSee('1.107')->assertSee('321')->assertDontSee('Buitenlandse Historiek');
        $this->assertSame(2,$page->viewData('history')->total());
        $page->assertSeeInOrder(['Leerlingen','Onderwijsaanbod','Evaluaties','Personeel','Vervangingen &amp; co-teaching','Beheer'],false)->assertSee('Individuele evaluaties (ICJ)')->assertSee('Klassikale evaluaties (KCJ)')->assertSee('DKO3-export');
        $platform=User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);
        $this->actingAs($platform)->get(route('platform.education.wizard.index',['school_id'=>$school->id]))->assertOk()->assertSee('1.107')->assertSeeInOrder(['Leerlingen','Onderwijsaanbod','Evaluaties','Personeel','Vervangingen &amp; co-teaching','Beheer'],false)->assertDontSee('Buitenlandse Historiek');
    }

    public function test_stages_create_master_data_and_only_commit_student_assignments_at_end(): void
    {
        $school=$this->academy('WIZ-A');
        $admin=$this->member($school,'school_admin');
        $teacher=$this->member($school,'teacher',['first_name'=>'Robin','last_name'=>'Docent']);
        $student=Student::create(['school_id'=>$school->id,'dko3_stamnummer'=>'0001','first_name'=>'Anna','last_name'=>'Test','is_active'=>true]);
        $domain=EducationDomain::create(['school_id'=>$school->id,'name'=>'Muziek','code'=>'Mu','is_active'=>true]);
        $program=EducationProgram::create(['school_id'=>$school->id,'education_domain_id'=>$domain->id,'name'=>'Muziek klassiek','kind'=>'regular','audience'=>'both','is_active'=>true]);
        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id]);
        $this->get(route('school.education.imports',['mode'=>'subjects']))->assertRedirect(route('school.education.wizard.index'));
        $this->post(route('school.education.wizard.start'),['file'=>$this->file(),'school_year'=>'2026-2027'])->assertRedirect();
        $draft=Dko3SubjectImportDraft::firstOrFail();
        $this->assertStringNotContainsString('Test, Anna',$draft->getRawOriginal('payload'));
        $this->get(route('school.education.wizard.show',['draft'=>$draft->id]))->assertOk()->assertSee('Vestigingsplaatsen controleren');
        $locKey=array_key_first($this->wizardGroups($draft,$school,1));
        $this->submit($draft,1,[$locKey=>['choice'=>'create','name'=>'Vestiging bevestigd']]);
        $this->assertSame(2,$draft->fresh()->stage);
        $location=SchoolLocation::where('school_id',$school->id)->where('name','Vestiging bevestigd')->firstOrFail();
        $this->assertDatabaseCount('student_subject_assignments',0);
        $this->get(route('school.education.wizard.show',['draft'=>$draft->id]))->assertOk()->assertSee('Vakken en domeinen controleren');
        $subjectKey=array_key_first($this->wizardGroups($draft,$school,2));
        $this->submit($draft,2,[$subjectKey=>['choice'=>'create','name'=>'Piano klassiek','domain'=>$domain->id,'type'=>'icj']]);
        $subject=EducationSubject::where('school_id',$school->id)->where('name','Piano klassiek')->firstOrFail();
        $this->assertSame('icj',$subject->evaluation_type);
        $this->assertSame(3,$draft->fresh()->stage);
        $this->get(route('school.education.wizard.show',['draft'=>$draft->id]))->assertOk()->assertSee('Graden en leerjaren controleren');
        $this->post(route('school.education.wizard.createMaster',['draft'=>$draft->id]),[
            'revision'=>$draft->fresh()->revision,'kind'=>'grade','domain_id'=>$domain->id,'grade_code'=>'2','years_youth'=>4,
        ])->assertSessionHasNoErrors();
        $gradeKey=array_key_first($this->wizardGroups($draft,$school,3));
        $this->assertSame('only',$this->wizardGroups($draft,$school,3)[$gradeKey]['target']);
        $this->get(route('school.education.wizard.show',['draft'=>$draft->id]))
            ->assertOk()->assertSee('Leerjaren per vak in dit bestand')->assertSee('2.1')
            ->assertDontSee('Te bevestigen koppelingen')->assertDontSee('Leerjaar of traject');
        $this->submit($draft,3);
        $this->assertSame('only',$draft->fresh()->payload['maps'][3][$gradeKey]);
        $this->assertDatabaseCount('education_grade_years',0);
        $this->assertSame(4,$draft->fresh()->stage);
        $this->assertDatabaseCount('education_subject_grade_years',0);
        \Illuminate\Support\Facades\DB::table('education_subject_grade_years')->insert([
            ['school_id'=>$school->id,'education_subject_id'=>$subject->id,'grade_code'=>'2.2','is_active'=>true,'created_at'=>now(),'updated_at'=>now()],
            ['school_id'=>$school->id,'education_subject_id'=>$subject->id,'grade_code'=>'2.1','is_active'=>false,'created_at'=>now(),'updated_at'=>now()],
        ]);
        $this->get(route('school.education.wizard.index'))->assertOk()->assertSee('Verdergaan');
        $this->submit($draft,4);
        $this->submit($draft,5);
        $this->assertSame(6,$draft->fresh()->stage);
        $lessonReview=$this->get(route('school.education.wizard.show',['draft'=>$draft->id]))->assertOk()->assertSee('Lessen en lesroosters controleren')->assertSee("Geen bruikbare les-ID");
        $this->post(route('school.education.wizard.commit',['draft'=>$draft->id]),['revision'=>$draft->fresh()->revision,'plan_hash'=>$lessonReview->viewData('plan')['hash'],'confirm'=>'1'])->assertStatus(409);
        $this->post(route('school.education.wizard.save',['draft'=>$draft->id]),['step'=>7,'revision'=>$draft->fresh()->revision,'plan_hash'=>$lessonReview->viewData('plan')['hash'],'confirm_review'=>'1'])->assertStatus(409);
        $this->confirmReviews($draft);
        $this->assertDatabaseCount('student_school_years',0);
        $review=$this->get(route('school.education.wizard.show',['draft'=>$draft->id]))->assertOk()->assertSee('Eindcontrole')->assertSee('Test, Anna');
        $plan=$review->viewData('plan');
        $this->assertSame(1,$plan['counts']['assignments']);
        $this->assertSame(1,$plan['counts']['domains']);
        $this->assertSame(0,$plan['counts']['programs']);
        $this->assertSame(0,$plan['counts']['subject_years_added']);
        $this->assertSame(1,$plan['counts']['subject_years_reactivated']);
        $this->assertDatabaseHas('education_subject_grade_years',['education_subject_id'=>$subject->id,'grade_code'=>'2.1','is_active'=>false]);
        $this->post(route('school.education.wizard.commit',['draft'=>$draft->id]),[
            'revision'=>$draft->fresh()->revision,'plan_hash'=>str_repeat('0',64),'confirm'=>'1',
        ])->assertSessionHasErrors('wizard');
        $this->assertDatabaseCount('student_subject_assignments',0);
        $this->post(route('school.education.wizard.commit',['draft'=>$draft->id]),[
            'revision'=>$draft->fresh()->revision,'plan_hash'=>$plan['hash'],'confirm'=>'1',
        ])->assertSessionHasNoErrors()->assertRedirect(route('school.education.wizard.index'));
        $sy=StudentSchoolYear::where('student_id',$student->id)->firstOrFail();
        $this->assertDatabaseHas('student_domain_enrollments',['student_school_year_id'=>$sy->id,'education_domain_id'=>$domain->id]);
        $this->assertDatabaseCount('student_program_enrollments',0);
        $enrollment=StudentSubjectEnrollment::where('student_school_year_id',$sy->id)->firstOrFail();
        $this->assertDatabaseHas('student_subject_assignments',['student_subject_enrollment_id'=>$enrollment->id,'teacher_user_id'=>$teacher->id,'school_location_id'=>$location->id,'grade_code'=>'2.1']);
        $this->assertDatabaseHas('education_subject_grade_years',['school_id'=>$school->id,'education_subject_id'=>$subject->id,'grade_code'=>'2.1','is_active'=>true]);
        $this->assertDatabaseHas('education_subject_grade_years',['school_id'=>$school->id,'education_subject_id'=>$subject->id,'grade_code'=>'2.2','is_active'=>true]);
        $this->assertSame('committed',$draft->fresh()->status);
        $this->assertNull($draft->fresh()->payload);

        // A replay of the same export does not duplicate assignments.
        $this->post(route('school.education.wizard.start'),['file'=>$this->file(),'school_year'=>'2026-2027'])->assertRedirect();
        $again=Dko3SubjectImportDraft::where('status','draft')->firstOrFail();
        $this->submit($again,1);$this->submit($again,2);
        $this->submit($again,3);
        $this->submit($again,4);$this->submit($again,5);
        $this->confirmReviews($again);
        $plan=$this->get(route('school.education.wizard.show',['draft'=>$again->id]))->assertOk()->viewData('plan');
        $this->assertSame(0,$plan['counts']['assignments']);
        $this->assertSame(1,$plan['counts']['existing_assignments']);
        $this->assertSame(0,$plan['counts']['subject_years_added']);
        $this->assertSame(0,$plan['counts']['subject_years_reactivated']);
        $this->post(route('school.education.wizard.commit',['draft'=>$again->id]),['revision'=>$again->fresh()->revision,'plan_hash'=>$plan['hash'],'confirm'=>'1'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('student_subject_assignments',1);
        $this->assertDatabaseCount('education_subject_grade_years',2);
    }

    public function test_cancellation_keeps_confirmed_master_data_and_rejects_foreign_choices_and_drafts(): void
    {
        $a=$this->academy('WIZ-B');$b=$this->academy('WIZ-C');
        $admin=$this->member($a,'school_admin');
        $other=$this->member($b,'school_admin');
        $peer=$this->member($a,'school_admin');
        $teacher=$this->member($a,'teacher');
        $foreign=SchoolLocation::create(['school_id'=>$b->id,'name'=>'Andere vestiging','is_active'=>true]);
        $this->actingAs($admin)->withSession(['active_school_id'=>$a->id]);
        $this->post(route('school.education.wizard.start'),['file'=>$this->file(),'school_year'=>'2026-2027'])->assertRedirect();
        $draft=Dko3SubjectImportDraft::firstOrFail();
        $key=array_key_first($this->wizardGroups($draft,$a,1));
        $this->post(route('school.education.wizard.save',['draft'=>$draft->id]),['step'=>1,'revision'=>0,'answers'=>[$key=>['choice'=>(string)$foreign->id]]])->assertSessionHasErrors('wizard');
        $this->assertSame(1,$draft->fresh()->stage);
        $this->actingAs($other)->withSession(['active_school_id'=>$b->id])->get(route('school.education.wizard.show',['draft'=>$draft->id]))->assertNotFound();
        $this->actingAs($peer)->withSession(['active_school_id'=>$a->id])->get(route('school.education.wizard.show',['draft'=>$draft->id]))->assertNotFound();
        $this->actingAs($teacher)->withSession(['active_school_id'=>$a->id])->get(route('school.education.wizard.index'))->assertForbidden();
        $this->actingAs($admin)->withSession(['active_school_id'=>$a->id]);
        $this->submit($draft,1,[$key=>['choice'=>'create','name'=>'Vestiging A']]);
        $this->post(route('school.education.wizard.cancel',['draft'=>$draft->id]),['revision'=>$draft->fresh()->revision,'confirm_cancel'=>'1'])->assertRedirect();
        $this->assertDatabaseHas('school_locations',['school_id'=>$a->id,'name'=>'Vestiging A']);
        $this->assertDatabaseCount('student_subject_assignments',0);
        $this->assertNull($draft->fresh()->payload);
    }

    public function test_platform_scope_and_ambiguous_student_names_are_not_automatically_grouped(): void
    {
        $school=$this->academy('WIZ-D');
        $other=$this->academy('WIZ-E');
        $platform=User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);
        $one=Student::create(['school_id'=>$school->id,'dko3_stamnummer'=>'11','first_name'=>'Anna','last_name'=>'Test','is_active'=>true]);
        $two=Student::create(['school_id'=>$school->id,'dko3_stamnummer'=>'12','first_name'=>'Anna','last_name'=>'Test','is_active'=>true]);
        Student::create(['school_id'=>$other->id,'dko3_stamnummer'=>'13','first_name'=>'Anna','last_name'=>'Test','is_active'=>true]);
        $this->actingAs($platform)->get(route('platform.education.wizard.index',['school_id'=>$school->id]))->assertOk();
        $this->post(route('platform.education.wizard.start',['school_id'=>$school->id]),[
            'file'=>$this->file("Test, Anna;Piano;2.1;Vestiging A;Docent, Robin\nTest, Anna;Piano;2.1;Vestiging A;Docent, Robin"),'school_year'=>'2026-2027',
        ])->assertRedirect();
        $draft=Dko3SubjectImportDraft::firstOrFail();
        $groups=$this->wizardGroups($draft,$school,5);
        $this->assertCount(2,$groups);
        foreach($groups as $g) {
            $this->assertNull($g['target']);
            $this->assertEqualsCanonicalizing([(string)$one->id,(string)$two->id],$g['candidateIds']);
        }
        $this->get(route('platform.education.wizard.show',['school_id'=>$other->id,'draft'=>$draft->id]))->assertNotFound();
    }

    public function test_grade_step_recognizes_valid_codes_and_preserves_old_confirmed_trajectories(): void
    {
        $school=$this->academy('WIZ-GRADE');
        $admin=$this->member($school,'school_admin');
        $domain=EducationDomain::create(['school_id'=>$school->id,'name'=>'Muziek','is_active'=>true]);
        $config=EducationDomainGrade::create(['school_id'=>$school->id,'education_domain_id'=>$domain->id,'grade_code'=>'2','label'=>'Graad 2','years_youth'=>4,'years_adult'=>3,'is_active'=>true]);
        $program=EducationProgram::create(['school_id'=>$school->id,'education_domain_id'=>$domain->id,'name'=>'Muziek klassiek','kind'=>'regular','audience'=>'both','is_active'=>true]);
        $oldYear=EducationGradeYear::create(['school_id'=>$school->id,'education_program_id'=>$program->id,'code'=>'2.1','grade'=>'2','study_year'=>1,'is_active'=>true]);
        $piano=EducationSubject::create(['school_id'=>$school->id,'education_domain_id'=>$domain->id,'name'=>'Piano','evaluation_type'=>'icj','is_active'=>true]);
        SchoolLocation::create(['school_id'=>$school->id,'name'=>'Vestiging A','is_active'=>true]);
        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id]);
        $rows="Test, Anna;Piano;2.1;Vestiging A;Docent, Robin\nTest, Anna;Piano;S.2;Vestiging A;Docent, Robin";
        $this->post(route('school.education.wizard.start'),['file'=>$this->file($rows),'school_year'=>'2026-2027'])->assertRedirect();
        $draft=Dko3SubjectImportDraft::firstOrFail();
        $this->submit($draft,1);$this->submit($draft,2);
        $groups=$this->wizardGroups($draft,$school,3);
        $valid=collect($groups)->firstWhere('gradeCode','2.1');
        $blocked=collect($groups)->firstWhere('gradeCode','S.2');
        $this->assertSame('only',$valid['target']);
        $this->assertNotNull($blocked['blocked']);
        $this->submit($draft,3);
        $this->assertSame(3,$draft->fresh()->stage);
        // Existing draft with an explicitly confirmed trajectory is retained.
        $payload=$draft->fresh()->payload;
        $payload['maps'][3][$valid['key']]='year:'.$oldYear->id;
        $draft->fresh()->update(['payload'=>$payload]);
        $this->assertSame('year:'.$oldYear->id,$this->wizardGroups($draft,$school,3)[$valid['key']]['target']);
        $this->post(route('school.education.wizard.createMaster',['draft'=>$draft->id]),[
            'revision'=>$draft->fresh()->revision,'kind'=>'grade','domain_id'=>$domain->id,'grade_code'=>'S','years_adult'=>2,
        ])->assertSessionHasNoErrors();
        $this->submit($draft,3);
        $this->assertSame(4,$draft->fresh()->stage);
        $this->assertSame('year:'.$oldYear->id,$draft->fresh()->payload['maps'][3][$valid['key']]);
        $this->assertSame('only',$draft->fresh()->payload['maps'][3][$blocked['key']]);
        $this->assertDatabaseCount('student_subject_assignments',0);
        $this->assertDatabaseCount('education_subject_grade_years',0);
        // A stale old trajectory still requires a conscious confirmation.
        $oldYear->update(['is_active'=>false]);
        $this->get(route('school.education.wizard.show',['draft'=>$draft->id,'step'=>3]))
            ->assertOk()->assertSee('eerder gekozen trajectkoppelingen')->assertSee('Geldige leerjaarcodes gebruiken en verder');
        $this->post(route('school.education.wizard.save',['draft'=>$draft->id]),[
            'step'=>3,'revision'=>$draft->fresh()->revision,'grade_only_all'=>'1',
        ])->assertSessionHasNoErrors();
        $this->assertSame('only',$draft->fresh()->payload['maps'][3][$valid['key']]);
        $this->assertSame(4,$draft->fresh()->stage);
    }

    public function test_duplicate_student_names_are_recognized_from_unique_existing_lesson_only(): void
    {
        $school=$this->academy('WIZ-REPEAT');
        $admin=$this->member($school,'school_admin');
        $teacher=$this->member($school,'teacher',['first_name'=>'Robin','last_name'=>'Docent']);
        $one=Student::create(['school_id'=>$school->id,'dko3_stamnummer'=>'11','first_name'=>'Anna','last_name'=>'Test','is_active'=>true]);
        $two=Student::create(['school_id'=>$school->id,'dko3_stamnummer'=>'12','first_name'=>'Anna','last_name'=>'Test','is_active'=>true]);
        $domain=EducationDomain::create(['school_id'=>$school->id,'name'=>'Muziek','is_active'=>true]);
        EducationDomainGrade::create(['school_id'=>$school->id,'education_domain_id'=>$domain->id,'grade_code'=>'2','label'=>'Graad 2','years_youth'=>4,'years_adult'=>3,'is_active'=>true]);
        $subject=EducationSubject::create(['school_id'=>$school->id,'education_domain_id'=>$domain->id,'name'=>'Piano','evaluation_type'=>'icj','is_active'=>true]);
        $location=SchoolLocation::create(['school_id'=>$school->id,'name'=>'Vestiging A','is_active'=>true]);
        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id]);
        $this->post(route('school.education.wizard.start'),['file'=>$this->file(),'school_year'=>'2026-2027'])->assertRedirect();
        $draft=Dko3SubjectImportDraft::firstOrFail();
        foreach([1,2,3,4] as $step)$this->submit($draft,$step);
        $groups=$this->wizardGroups($draft,$school,5);$key=array_key_first($groups);
        $this->assertNull($groups[$key]['target']);
        $this->submit($draft,5,[$key=>['choice'=>(string)$two->id]]);
        $this->confirmReviews($draft);
        $plan=$this->get(route('school.education.wizard.show',['draft'=>$draft->id]))->assertOk()->viewData('plan');
        $this->post(route('school.education.wizard.commit',['draft'=>$draft->id]),['revision'=>$draft->fresh()->revision,'plan_hash'=>$plan['hash'],'confirm'=>'1'])->assertSessionHasNoErrors();
        $this->post(route('school.education.wizard.start'),['file'=>$this->file(),'school_year'=>'2026-2027'])->assertRedirect();
        $again=Dko3SubjectImportDraft::where('status','draft')->firstOrFail();
        foreach([1,2,3,4] as $step)$this->submit($again,$step);
        $groups=$this->wizardGroups($again,$school,5);$key=array_key_first($groups);
        $this->assertSame((string)$two->id,$groups[$key]['target']);
        $this->assertTrue($groups[$key]['remembered']);
        $this->get(route('school.education.wizard.show',['draft'=>$again->id]))->assertOk()->assertSee('Eerder gekoppeld');
        $payload=$again->fresh()->payload;
        $extra=$payload['rows'][0];$extra['line']+=100;$payload['rows'][]=$extra;
        $wizard=app(Dko3SubjectImportWizard::class);
        $catalog=$wizard->catalog($school);
        foreach($wizard->groups(5,$payload,$catalog,'2026-2027') as $group)$this->assertNull($group['target']);
        foreach($wizard->groups(5,$again->fresh()->payload,$catalog,'2027-2028') as $group)$this->assertNull($group['target']);
        $year=StudentSchoolYear::create(['school_id'=>$school->id,'student_id'=>$one->id,'school_year'=>'2026-2027','status'=>'enrolled']);
        $e=StudentSubjectEnrollment::create(['school_id'=>$school->id,'student_school_year_id'=>$year->id,'education_subject_id'=>$subject->id,'is_active'=>true]);
        StudentSubjectAssignment::create(['school_id'=>$school->id,'student_subject_enrollment_id'=>$e->id,'teacher_user_id'=>$teacher->id,'school_location_id'=>$location->id,'grade_code'=>'2.1']);
        $groups=$this->wizardGroups($again,$school,5);
        $this->assertNull($groups[array_key_first($groups)]['target']);
    }

    public function test_subject_review_suggests_similar_names_and_applies_only_explicit_evaluation_decisions(): void
    {
        $school=$this->academy('WIZ-TYPES');
        $other=$this->academy('WIZ-OTHER-TYPES');
        $admin=$this->member($school,'school_admin');
        $domain=EducationDomain::create(['school_id'=>$school->id,'name'=>'Woord','is_active'=>true]);
        $foreignDomain=EducationDomain::create(['school_id'=>$other->id,'name'=>'Woord','is_active'=>true]);
        $story=EducationSubject::create(['school_id'=>$school->id,'education_domain_id'=>$domain->id,'name'=>'Storytelling','evaluation_type'=>'icj','is_active'=>true]);
        $stage=EducationSubject::create(['school_id'=>$school->id,'education_domain_id'=>$domain->id,'name'=>'Speltheater','evaluation_type'=>'icj','is_active'=>true]);
        $foreign=EducationSubject::create(['school_id'=>$other->id,'education_domain_id'=>$foreignDomain->id,'name'=>'Story-telling','evaluation_type'=>'icj','is_active'=>true]);
        SchoolLocation::create(['school_id'=>$school->id,'name'=>'Vestiging A','is_active'=>true]);
        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id]);
        $header='stamnummer;naam;voornaam;persoonid;domein;vaknaam;vakofficilenaam;vakcode;graadleerjaar;lesid;vestigingsplaats;benamingles;lokaal;lesmomenten;klasleerkracht;alleleerkrachtenzonderinterims;alleleerkrachtenmetinterims';
        $rows=[
            '00011;Test;Anna;101;Woord;Story-telling;Storytelling;00000101;2.1;500;Vestiging A;Groep;L1;wo 15:15-17:15 (wekelijks);Docent, Robin;Docent, Robin;Docent, Robin',
            '00011;Test;Anna;101;Woord;Speltheater;Speltheater;00000102;2.1;501;Vestiging A;Groep;L1;wo 15:15-17:15 (wekelijks);Docent, Robin;Docent, Robin;Docent, Robin',
        ];
        $file=UploadedFile::fake()->createWithContent('lessen.csv',$header."\n".implode("\n",$rows)."\n");
        $this->post(route('school.education.wizard.start'),['file'=>$file,'school_year'=>'2026-2027'])->assertSessionHasNoErrors();
        $draft=Dko3SubjectImportDraft::firstOrFail();
        $this->submit($draft,1);
        $groups=$this->wizardGroups($draft,$school,2);
        $s=collect($groups)->firstWhere('name','Story-telling');
        $g=collect($groups)->firstWhere('name','Speltheater');
        $this->assertNull($s['target']);
        $this->assertContains((string)$story->id,$s['suggestionIds']);
        $this->assertNotContains((string)$foreign->id,$s['suggestionIds']);
        $this->get(route('school.education.wizard.show',['draft'=>$draft->id]))->assertOk()->assertSee('Voorgestelde bestaande vakken')->assertSee('Alle mogelijke voorstellen overnemen');
        $this->post(route('school.education.wizard.save',['draft'=>$draft->id]),[
            'step'=>2,'revision'=>$draft->fresh()->revision,'evaluation_choices'=>[$g['key']=>'apply:'.$foreign->id.':icj:kcj'],
        ])->assertSessionHasErrors('wizard');
        $this->assertSame('icj',$foreign->fresh()->evaluation_type);
        $this->post(route('school.education.wizard.save',['draft'=>$draft->id]),[
            'step'=>2,'revision'=>$draft->fresh()->revision,'answers'=>[$s['key']=>['choice'=>(string)$story->id]],
            'evaluation_choices'=>[$g['key']=>'apply:'.$g['typeSignature']],
        ])->assertSessionHasNoErrors();
        $this->assertSame('kcj',$stage->fresh()->evaluation_type);
        $this->assertSame('Speltheater',$stage->fresh()->dko3_official_name);
        $this->assertSame('00000102',$stage->fresh()->dko3_subject_code);
        $this->assertSame('Speltheater',$stage->fresh()->subject_category);
        $this->assertSame('Storytelling',$story->fresh()->dko3_official_name);
        $this->assertNull($foreign->fresh()->dko3_official_name);
        $this->assertSame(2,$draft->fresh()->stage);
        $s=$this->wizardGroups($draft,$school,2)[$s['key']];
        $this->post(route('school.education.wizard.save',['draft'=>$draft->id]),[
            'step'=>2,'revision'=>$draft->fresh()->revision,'evaluation_choices'=>[$s['key']=>'keep:'.$s['typeSignature']],
        ])->assertSessionHasNoErrors();
        $this->assertSame('icj',$story->fresh()->evaluation_type);
        $this->assertSame(3,$draft->fresh()->stage);
    }

    public function test_dko3_subject_metadata_preserves_local_classification_and_source_identity(): void
    {
        $school=$this->academy('META-A');
        $other=$this->academy('META-B');
        $domain=EducationDomain::create(['school_id'=>$school->id,'name'=>'Muziek','is_active'=>true]);
        $subject=EducationSubject::create(['school_id'=>$school->id,'education_domain_id'=>$domain->id,'name'=>'BP orgel (klassiek)','evaluation_type'=>'icj','is_active'=>true,'music_style'=>'Eigen stijl']);
        $source=['subject_code'=>'00001234','official_subject'=>'Begeleidingspraktijk: klassiek: orgel','domain'=>'Muziek'];
        $this->assertSame(['subject_category'=>'Begeleidingspraktijk','music_style'=>'Klassiek','instrument_name'=>'orgel'],\App\Support\Dko3SubjectMetadata::describe($source['official_subject'],$source['domain']));
        \App\Support\Dko3SubjectMetadata::fill($other,$subject,$source);
        $this->assertNull($subject->fresh()->dko3_official_name);
        \App\Support\Dko3SubjectMetadata::fill($school,$subject,$source);
        $subject->refresh();
        $this->assertSame('00001234',$subject->dko3_subject_code);
        $this->assertSame($source['official_subject'],$subject->dko3_official_name);
        $this->assertSame('Begeleidingspraktijk',$subject->subject_category);
        $this->assertSame('Eigen stijl',$subject->music_style);
        $this->assertSame('orgel',$subject->instrument_name);
        $this->assertSame('BP orgel (klassiek)',$subject->name);
        $this->assertSame('icj',$subject->evaluation_type);
        \App\Support\Dko3SubjectMetadata::fill($school,$subject,['subject_code'=>'999','official_subject'=>'Ander vak','domain'=>'Muziek']);
        $this->assertSame($source['official_subject'],$subject->fresh()->dko3_official_name);
        $this->assertNull(\App\Support\Dko3SubjectMetadata::describe('Beeldatelier: vrij: vorm','Beeld')['instrument_name']);
    }

    public function test_new_worklists_use_person_ids_and_import_real_lessons_with_mixed_years_and_subjects(): void
    {
        $school=$this->academy('WORKLIST');
        $admin=$this->member($school,'school_admin');
        $teacher=$this->member($school,'teacher',['first_name'=>'Robin','last_name'=>'Docent']);
        $domain=EducationDomain::create(['school_id'=>$school->id,'name'=>'Muziek','is_active'=>true]);
        EducationDomainGrade::create(['school_id'=>$school->id,'education_domain_id'=>$domain->id,'grade_code'=>'2','label'=>'Graad 2','years_youth'=>4,'years_adult'=>3,'is_active'=>true]);
        $subject=EducationSubject::create(['school_id'=>$school->id,'education_domain_id'=>$domain->id,'name'=>'Muziekleer','evaluation_type'=>'kcj','is_active'=>true]);
        $other=EducationSubject::create(['school_id'=>$school->id,'education_domain_id'=>$domain->id,'name'=>'Muziekatelier','evaluation_type'=>'kcj','is_active'=>true]);
        $location=SchoolLocation::create(['school_id'=>$school->id,'name'=>'Vestiging A','is_active'=>true]);
        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id]);
        $file=UploadedFile::fake()->createWithContent('leerlingen.csv',"stamnummer;naam;voornaam;roepnaam;persoonid;domein\n00011;Test;Anna;An;101;Muziek\n00012;Test;Anna;Anna;102;Muziek\n");
        $this->post(route('school.students.preview'),['file'=>$file,'school_year'=>'2026-2027'])->assertOk();
        $this->post(route('school.students.commit'),['token'=>session('student_import_token'),'confirm'=>'1'])->assertSessionHasNoErrors();
        $one=Student::where('school_id',$school->id)->where('dko3_stamnummer','00011')->firstOrFail();
        $two=Student::where('school_id',$school->id)->where('dko3_stamnummer','00012')->firstOrFail();
        $this->assertSame('101',$one->dko3_person_id);
        $this->assertSame('An',$one->preferred_name);
        $makeFile=function($schedule='wo 15:15-17:15 (wekelijks)'){
            $header='stamnummer;naam;voornaam;persoonid;domein;vaknaam;vakofficilenaam;vakcode;graadleerjaar;lesid;vestigingsplaats;benamingles;lokaal;lesmomenten;klasleerkracht;alleleerkrachtenzonderinterims;alleleerkrachtenmetinterims';
            $rows=[
                "00011;Test;Anna;101;Muziek;Muziekleer;Muziekleer;00000101;2.1;500;Vestiging A;Gemengde groep;L1;$schedule;Docent, Robin;Docent, Robin;Docent, Robin",
                "00012;Test;Anna;102;Muziek;Muziekleer;Muziekleer;00000101;2.2;500;Vestiging A;Gemengde groep;L1;$schedule;Docent, Robin;Docent, Robin;Docent, Robin",
                "00011;Test;Anna;101;Muziek;Muziekatelier;Muziekatelier;00000102;2.1;500;Vestiging A;Gemengde groep;L1;$schedule;Docent, Robin;Docent, Robin;Docent, Robin",
            ];
            return UploadedFile::fake()->createWithContent('lessen.csv',$header."\n".implode("\n",$rows)."\n");
        };
        $import=function($schedule=null) use($makeFile,$school){
            $file=$schedule===null?$makeFile():$makeFile($schedule);
            $this->post(route('school.education.wizard.start'),['file'=>$file,'school_year'=>'2026-2027'])->assertSessionHasNoErrors();
            $draft=Dko3SubjectImportDraft::where('status','draft')->firstOrFail();
            foreach([1,2,3,4,5] as $step)$this->submit($draft,$step);
            $this->assertSame(6,$draft->fresh()->stage);
            $this->get(route('school.education.wizard.show',['draft'=>$draft->id]))->assertOk()->assertSee('Lessen en lesroosters controleren')->assertSee('Gemengde groep')->assertSee('500');
            $firstPlan=$this->get(route('school.education.wizard.show',['draft'=>$draft->id]))->assertOk()->viewData('plan');
            $this->post(route('school.education.wizard.save',['draft'=>$draft->id]),['step'=>6,'revision'=>$draft->fresh()->revision,'plan_hash'=>$firstPlan['hash'],'confirm_review'=>'1'])->assertSessionHasNoErrors();
            $this->get(route('school.education.wizard.show',['draft'=>$draft->id]))->assertOk()->assertSee('Lesgroepen en groepsindelingen controleren')->assertSee('Muziekatelier')->assertSee('2.2');
            $this->post(route('school.education.wizard.save',['draft'=>$draft->id]),['step'=>7,'revision'=>$draft->fresh()->revision,'plan_hash'=>$firstPlan['hash'],'confirm_review'=>'1'])->assertSessionHasNoErrors();
            $this->assertSame(8,$draft->fresh()->stage);
            $review=$this->get(route('school.education.wizard.show',['draft'=>$draft->id]))->assertOk()->assertSee('DKO3-lessen en lesgroepen');
            $plan=$review->viewData('plan');
            $this->assertSame([],$plan['issues']);
            $this->post(route('school.education.wizard.commit',['draft'=>$draft->id]),['revision'=>$draft->fresh()->revision,'plan_hash'=>$plan['hash'],'confirm'=>'1'])->assertSessionHasNoErrors();
            return $plan;
        };
        $plan=$import();
        $this->assertSame(1,$plan['counts']['lessons_new']);
        $this->assertSame(2,$plan['counts']['lesson_groups_new']);
        $this->assertSame(3,$plan['counts']['lesson_members_new']);
        $this->assertDatabaseCount('dko3_lessons',1);
        $this->assertDatabaseCount('dko3_lesson_assignments',3);
        $this->assertDatabaseCount('lesson_groups',2);
        $this->assertDatabaseCount('lesson_group_members',3);
        $this->assertDatabaseCount('student_subject_assignments',3);
        $this->assertDatabaseHas('lesson_groups',['education_subject_id'=>$subject->id,'weekday'=>3,'starts_at'=>'15:15:00','ends_at'=>'17:15:00']);
        $this->assertDatabaseHas('student_subject_enrollments',['student_school_year_id'=>StudentSchoolYear::where('student_id',$two->id)->value('id'),'education_subject_id'=>$subject->id,'grade'=>'2.2']);
        $plan=$import('vr  18:45-19:45 en 20:00-22:00 (wekelijks)');
        $this->assertSame(1,$plan['counts']['lessons_updated']);
        $this->assertSame(0,$plan['counts']['lesson_groups_new']);
        $this->assertSame(0,$plan['counts']['lesson_members_new']);
        $this->assertDatabaseCount('lesson_groups',2);
        $this->assertDatabaseCount('lesson_group_members',3);
        $this->assertDatabaseHas('dko3_lessons',['school_id'=>$school->id,'source_id'=>'500','schedule'=>'vr  18:45-19:45 en 20:00-22:00 (wekelijks)']);
        $this->get(route('school.lesson-groups.index'))->assertOk()->assertSee('18:45-19:45 en 20:00-22:00');
        $this->get(route('school.students.edit',['student'=>$one->id]))->assertOk()->assertSee('18:45-19:45 en 20:00-22:00');
        $dossier=$this->get(route('school.students.show',['student'=>$one->id]))->assertOk()->assertSee('Lesgroepen')->assertSee('Lesrooster')->assertSee('18:45-19:45 en 20:00-22:00')->assertSee('L1')->assertSee('Muziekatelier');
        $this->assertCount(1,$dossier->viewData('timetable'));
        $dossier->assertSee('Klassikaal (KCJ)');
        $this->assertSame(['kcj'],$dossier->viewData('timetable')->first()['evaluation_types']);
        $this->assertCount(2,$dossier->viewData('groups')->unique('id'));
        $staffSchedule=$this->get(route('school.staff-teaching.show',['user'=>$teacher->id]))->assertOk()->assertSee('Lesrooster uit DKO3')->assertSee('18:45-19:45 en 20:00-22:00')->assertSee('Klassikaal (KCJ)');
        $this->assertSame(['kcj'],$staffSchedule->viewData('lessonSchedule')->first()['evaluation_types']);
        $this->actingAs($teacher)->withSession(['active_school_id'=>$school->id])
            ->get(route('school.my-teaching.index'))->assertOk()->assertSee('Lesrooster uit DKO3')->assertSee('18:45-19:45 en 20:00-22:00');
        $this->get(route('school.my-teaching.index',['view'=>'students']))->assertOk()->assertSee('18:45-19:45 en 20:00-22:00');
        $unrelated=$this->member($school,'teacher');
        $this->actingAs($unrelated)->withSession(['active_school_id'=>$school->id])
            ->get(route('school.my-teaching.index'))->assertOk()->assertDontSee('18:45-19:45 en 20:00-22:00');
        $this->assertNull(\App\Support\Dko3LessonSynchronizer::singleMeeting('volgende les: za 19/12 19:30-21:30')['weekday']);
    }
}
