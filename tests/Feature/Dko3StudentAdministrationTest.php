<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Support\Dko3StudentSpreadsheet;
use App\Support\SchoolRoleCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class Dko3StudentAdministrationTest extends TestCase
{
    use RefreshDatabase;

    private function academy(string $code): School
    {
        $school = School::create([
            'name' => 'Academie '.$code,
            'code' => $code,
            'slug' => strtolower($code),
            'country_code' => 'BE',
            'is_active' => true,
        ]);
        SchoolRoleCatalog::ensureFor($school);
        return $school;
    }

    private function member(School $school, string $role): User
    {
        $user = User::factory()->create(['is_active' => true, 'is_platform_admin' => false]);
        $user->schools()->attach($school->id, ['role' => $role, 'is_active' => true]);
        return $user;
    }

    private function sampleCsv(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('alleleerlingen.csv',
            "stamnummer;naam;voornaam\n000123001;Voorbeeld;Alex\n000123002;Voorbeeld;Robin\n");
    }

    public function test_school_manager_can_preview_and_commit_csv_without_deactivating_missing_students(): void
    {
        Storage::fake('local');
        $school = $this->academy('A');
        $admin = $this->member($school, 'school_admin');
        $other = Student::create([
            'school_id' => $school->id,
            'dko3_stamnummer' => '000000001',
            'first_name' => 'Bestaand',
            'last_name' => 'Kind',
            'is_active' => true,
        ]);

        $this->actingAs($admin)->withSession(['active_school_id' => $school->id])
            ->post(route('school.students.preview'), [
                'file' => $this->sampleCsv(), 'school_year' => '2026-2027',
            ])->assertOk()->assertSee('2')->assertSee('000123001')
              ->assertSee('2026-2027');

        $token = session('student_import_token');
        $this->assertNotEmpty($token);

        $this->post(route('school.students.commit'), ['token' => $token, 'confirm' => '1'])
            ->assertRedirect(route('school.students.index'));

        $this->assertDatabaseHas('students', [
            'school_id' => $school->id, 'dko3_stamnummer' => '000123001',
            'first_name' => 'Alex', 'last_name' => 'Voorbeeld',
        ]);
        $this->assertTrue($other->fresh()->is_active);
        $this->assertSame(3, Student::where('school_id', $school->id)->count());
        $this->assertDatabaseHas('student_school_years', [
            'school_id' => $school->id,
            'school_year' => '2026-2027',
            'status' => 'enrolled',
        ]);
        $this->assertSame(2, \App\Models\StudentSchoolYear::where('school_id', $school->id)
            ->where('school_year', '2026-2027')->count());

        // Re-import does not create duplicates.
        $this->post(route('school.students.preview'), ['file' => $this->sampleCsv()])->assertOk();
        $this->post(route('school.students.commit'), [
            'token' => session('student_import_token'), 'confirm' => '1',
        ])->assertRedirect();
        $this->assertSame(3, Student::where('school_id', $school->id)->count());
    }

    public function test_teacher_without_students_manage_cannot_import_or_write(): void
    {
        $school = $this->academy('A');
        $teacher = $this->member($school, 'teacher');
        $this->actingAs($teacher)->withSession(['active_school_id' => $school->id]);
        $this->get(route('school.students.index'))->assertRedirect(route('school.my-teaching.index',['view'=>'students']));
        $this->get(route('school.students.import'))->assertForbidden();
        $this->post(route('school.students.preview'), ['file' => $this->sampleCsv()])->assertForbidden();
        $this->post(route('school.students.store'), [
            'dko3_stamnummer' => '00111', 'first_name' => 'Test',
            'last_name' => 'Leerling', 'is_active' => '1',
        ])->assertForbidden();
    }

    public function test_student_from_other_school_cannot_be_edited_through_id(): void
    {
        $a = $this->academy('A');
        $b = $this->academy('B');
        $manager = $this->member($a, 'school_admin');
        $other = Student::create([
            'school_id' => $b->id, 'dko3_stamnummer' => '111',
            'first_name' => 'Andere', 'last_name' => 'Academie',
        ]);
        $this->actingAs($manager)->withSession(['active_school_id' => $a->id]);
        $this->get(route('school.students.edit', $other))->assertNotFound();
        $this->put(route('school.students.update', $other), [
            'dko3_stamnummer' => '111', 'first_name' => 'Gewijzigd',
            'last_name' => 'Academie', 'is_active' => '1',
        ])->assertNotFound();
        $this->assertSame('Andere', $other->fresh()->first_name);
    }

    public function test_preview_does_not_write_when_duplicate_stamnummer_is_present(): void
    {
        $school = $this->academy('A');
        $user = $this->member($school, 'school_admin');
        $file = UploadedFile::fake()->createWithContent('dubbel.csv',
            "stamnummer;naam;voornaam\n0001;Eerste;Jan\n0001;Tweede;Jan\n");
        $this->actingAs($user)->withSession(['active_school_id' => $school->id])
            ->post(route('school.students.preview'), ['file' => $file])
            ->assertRedirect()->assertSessionHasErrors('file');
        $this->assertDatabaseCount('students', 0);
    }

    public function test_xlsx_parser_reads_dko3_columns_and_preserves_leading_zeroes(): void
    {
        if (!class_exists(ZipArchive::class)) $this->markTestSkipped('ZIP-extensie vereist.');
        $path = tempnam(sys_get_temp_dir(), 'dko3-').'.xlsx';
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?>'.
            '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.
            '<row r="1"><c r="A1" t="inlineStr"><is><t>stamnummer</t></is></c>'.
            '<c r="B1" t="inlineStr"><is><t>naam</t></is></c>'.
            '<c r="C1" t="inlineStr"><is><t>voornaam</t></is></c></row>'.
            '<row r="2"><c r="A2" t="inlineStr"><is><t>000123001</t></is></c>'.
            '<c r="B2" t="inlineStr"><is><t>Voorbeeld</t></is></c>'.
            '<c r="C2" t="inlineStr"><is><t>Leerling</t></is></c></row>'.
            '</sheetData></worksheet>');
        $zip->close();
        try {
            $result = Dko3StudentSpreadsheet::read($path, 'xlsx');
            $this->assertSame(0, $result['total_errors']);
            $this->assertSame('000123001', $result['rows'][0]['dko3_stamnummer']);
            $this->assertSame('Leerling', $result['rows'][0]['first_name']);
        } finally {
            @unlink($path);
        }
    }
    public function test_student_edit_renders_subject_enrollments_in_school_and_platform(): void
    {
        $school = $this->academy('EDIT-SUBJECTS');
        $admin = $this->member($school, 'school_admin');
        $platform = User::factory()->create(['is_active' => true, 'is_platform_admin' => true]);
        $student = Student::create([
            'school_id' => $school->id, 'dko3_stamnummer' => '005001',
            'first_name' => 'Sam', 'last_name' => 'Test', 'is_active' => true,
        ]);
        $schoolYear = \App\Models\StudentSchoolYear::create([
            'school_id' => $school->id, 'student_id' => $student->id,
            'school_year' => '2026-2027', 'status' => 'enrolled',
        ]);
        $domain = \App\Models\EducationDomain::create([
            'school_id' => $school->id, 'name' => 'Muziek', 'code' => 'Mu', 'is_active' => true,
        ]);
        $subject = \App\Models\EducationSubject::create([
            'school_id' => $school->id, 'education_domain_id' => $domain->id,
            'name' => 'Piano', 'discipline' => 'Piano', 'evaluation_type' => 'icj', 'is_active' => true,
        ]);
        \App\Models\StudentSubjectEnrollment::create([
            'school_id' => $school->id, 'student_school_year_id' => $schoolYear->id,
            'education_subject_id' => $subject->id, 'grade' => '2.3', 'study_year' => '2.3',
            'is_active' => true,
        ]);
        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id]);
        $this->get(route('school.students.index'))->assertOk()->assertSee(route('school.students.show',['student'=>$student->id]),false);
        $this->get(route('school.students.show',['student'=>$student->id]))->assertOk()->assertSee('Sam Test')->assertSee('Piano')->assertSee('Lesgroepen')->assertSee('Lesrooster');
        $this->get(route('school.students.show',['student'=>$student->id,'school_year'=>'2025-2026']))->assertNotFound();
        $this->actingAs($this->member($school,'teacher'))->withSession(['active_school_id'=>$school->id])->get(route('school.students.show',['student'=>$student->id]))->assertForbidden();
        $foreignSchool=$this->academy('DOSSIER-FOREIGN');
        $this->actingAs($this->member($foreignSchool,'school_admin'))->withSession(['active_school_id'=>$foreignSchool->id])->get(route('school.students.show',['student'=>$student->id]))->assertNotFound();
        $this->actingAs($platform)->get(route('platform.students.show',['student'=>$student->id,'school_id'=>$foreignSchool->id]))->assertNotFound();
        $this->get(route('platform.students.show',['student'=>$student->id,'school_id'=>$school->id]))->assertOk()->assertSee('Piano');
        $this->actingAs($admin)->withSession(['active_school_id' => $school->id])
            ->get(route('school.students.edit', ['student' => $student->id]))
            ->assertOk()->assertSee('Vakken en lesgegevens per schooljaar')
            ->assertSee('Piano')->assertSee('Vakinschrijvingen importeren uit DKO3');
        $this->actingAs($platform)
            ->get(route('platform.students.edit', ['student' => $student->id, 'school_id' => $school->id]))
            ->assertOk()->assertSee('Vakken en lesgegevens per schooljaar')
            ->assertSee('Piano')->assertSee('Vakinschrijvingen importeren uit DKO3');
    }


    public function test_student_domain_year_filters_sorting_and_page_size_in_both_admins(): void
    {
        $school=$this->academy('FILTER-DOM');
        $other=$this->academy('FILTER-OTHER');
        $music=\App\Models\EducationDomain::create(['school_id'=>$school->id,'name'=>'Muziek','code'=>'Mu','is_active'=>true]);
        $art=\App\Models\EducationDomain::create(['school_id'=>$school->id,'name'=>'Beeld','code'=>'Be','is_active'=>true]);
        $foreign=\App\Models\EducationDomain::create(['school_id'=>$other->id,'name'=>'Woord','code'=>'Wo','is_active'=>true]);
        $make=function ($number,$name,$years) use ($school) {
            $student=Student::create(['school_id'=>$school->id,'dko3_stamnummer'=>$number,'first_name'=>'Test','last_name'=>$name,'is_active'=>true]);
            foreach ($years as $year=>$domains) {
                $sy=\App\Models\StudentSchoolYear::create(['school_id'=>$school->id,'student_id'=>$student->id,'school_year'=>$year,'status'=>'enrolled']);
                foreach ($domains as $domain) \App\Models\StudentDomainEnrollment::create(['school_id'=>$school->id,'student_school_year_id'=>$sy->id,'education_domain_id'=>$domain->id,'is_active'=>true]);
            }
            return $student;
        };
        $a=$make('00001','Alfa',['2025-2026'=>[$music],'2026-2027'=>[$art]]);
        $b=$make('00002','Beta',['2025-2026'=>[$music]]);
        $c=$make('00003','Gamma',['2026-2027'=>[]]);
        $admin=$this->member($school,'school_admin');
        $platform=User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);
        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id]);
        $getIds=fn ($response)=>$response->assertOk()->viewData('students')->getCollection()->pluck('id')->all();
        $this->assertSame([$a->id,$b->id,$c->id],$getIds($this->get(route('school.students.index',['sort'=>'domain','direction'=>'asc']))));
        $this->assertSame([$b->id,$a->id,$c->id],$getIds($this->get(route('school.students.index',['sort'=>'domain','direction'=>'desc']))));
        $this->assertSame([$b->id,$a->id,$c->id],$getIds($this->get(route('school.students.index',['sort'=>'school_year','direction'=>'asc']))));
        $this->assertSame([$a->id],$getIds($this->get(route('school.students.index',['domain_id'=>$art->id,'school_year'=>'2026-2027']))));
        $this->assertSame([],$getIds($this->get(route('school.students.index',['domain_id'=>$music->id,'school_year'=>'2026-2027']))));
        $this->assertSame([$c->id],$getIds($this->get(route('school.students.index',['domain_id'=>'none']))));
        $this->get(route('school.students.index',['domain_id'=>$foreign->id]))->assertNotFound();
        $this->assertSame([$a->id,$b->id],$getIds($this->get(route('school.students.index',['domain_ids'=>[$music->id,$art->id]]))));
        $this->assertSame([$a->id,$c->id],$getIds($this->get(route('school.students.index',['domain_ids'=>[$art->id,'none'],'school_year'=>'2026-2027']))));
        $this->assertSame([$a->id],$getIds($this->get(route('school.students.index',['domain_ids'=>[$music->id,$art->id],'school_year'=>'2026-2027']))));
        $this->get(route('school.students.index',['domain_ids'=>[$music->id,$foreign->id]]))->assertNotFound();
        $this->assertSame(50,$this->get(route('school.students.index'))->assertOk()->viewData('students')->perPage());
        $this->actingAs($platform);
        $response=$this->get(route('platform.students.index',['school_id'=>$school->id,'domain_id'=>$music->id,'school_year'=>'2025-2026','per_page'=>100]));
        $this->assertSame([$a->id,$b->id],$getIds($response));
        $this->assertSame(100,$response->viewData('students')->perPage());
        $this->assertSame([$a->id,$b->id],$getIds($this->get(route('platform.students.index',['school_id'=>$school->id,'domain_ids'=>[$music->id,$art->id]]))));
    }

    public function test_student_subject_section_supports_add_close_and_permanent_correction(): void
    {
        $school=$this->academy('DOSSIER-SUBJECTS');
        $other=$this->academy('DOSSIER-OTHER');
        $admin=$this->member($school,'school_admin');
        $teacher=$this->member($school,'teacher');
        $student=Student::create(['school_id'=>$school->id,'dko3_stamnummer'=>'00001','first_name'=>'Anna','last_name'=>'Test','is_active'=>true]);
        $year=\App\Models\StudentSchoolYear::create(['school_id'=>$school->id,'student_id'=>$student->id,'school_year'=>'2026-2027','status'=>'enrolled']);
        $domain=\App\Models\EducationDomain::create(['school_id'=>$school->id,'name'=>'Muziek','is_active'=>true]);
        \App\Models\EducationDomainGrade::create(['school_id'=>$school->id,'education_domain_id'=>$domain->id,'grade_code'=>'2','label'=>'Graad 2','years_youth'=>4,'years_adult'=>3,'is_active'=>true]);
        $subject=\App\Models\EducationSubject::create(['school_id'=>$school->id,'education_domain_id'=>$domain->id,'name'=>'Piano','evaluation_type'=>'icj','is_active'=>true]);
        $location=\App\Models\SchoolLocation::create(['school_id'=>$school->id,'name'=>'Vestiging A','is_active'=>true]);
        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id]);
        $url=route('school.students.subjects.store',['student'=>$student->id]);
        $data=['student_school_year_id'=>$year->id,'education_subject_id'=>$subject->id,'teacher_id'=>$teacher->id,'location_id'=>$location->id,'grade_code'=>'2.1'];
        $this->post($url,$data)->assertSessionHasNoErrors();
        $e=\App\Models\StudentSubjectEnrollment::where('student_school_year_id',$year->id)->firstOrFail();
        $a=$e->assignments()->firstOrFail();
        $this->post($url,$data)->assertSessionHasErrors('assignment');
        $this->get(route('school.students.edit',['student'=>$student->id]))->assertOk()->assertSee('Vak toevoegen')->assertSee('Verwijderen')->assertSee('Afsluiten');
        $this->put(route('school.students.subjects.update',['enrollment'=>$e->id]),['is_active'=>0])->assertSessionHasNoErrors();
        $this->assertNotNull($a->fresh()->ended_at);
        $this->assertFalse($e->fresh()->is_active);
        $this->put(route('school.students.subjects.update',['enrollment'=>$e->id]),['is_active'=>1])->assertSessionHasNoErrors();
        $this->assertNotNull($a->fresh()->ended_at);
        $this->post($url,$data+['restore_ended'=>1])->assertSessionHasNoErrors();
        $this->assertNull($a->fresh()->ended_at);
        $delete=route('school.students.subjects.destroy',['enrollment'=>$e->id]);
        $this->delete($delete)->assertSessionHasErrors('confirm_delete');
        $this->actingAs($this->member($other,'school_admin'))->withSession(['active_school_id'=>$other->id])->delete($delete,['confirm_delete'=>1])->assertNotFound();
        $this->actingAs($teacher)->withSession(['active_school_id'=>$school->id])->delete($delete,['confirm_delete'=>1])->assertForbidden();
        $platform=User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);
        $this->actingAs($platform)->delete(route('platform.students.subjects.destroy',['school_id'=>$school->id,'enrollment'=>$e->id]),['confirm_delete'=>1])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('student_subject_enrollments',['id'=>$e->id]);
        $this->assertDatabaseMissing('student_subject_assignments',['id'=>$a->id]);
        $this->assertDatabaseMissing('student_subject_assignment_events',['assignment_id'=>$a->id]);
        $this->assertDatabaseHas('education_subjects',['id'=>$subject->id]);
        $this->assertDatabaseHas('students',['id'=>$student->id]);
    }
}
