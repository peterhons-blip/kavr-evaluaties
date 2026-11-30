<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\Student;
use App\Models\StudentSchoolYear;
use App\Models\User;
use App\Support\SchoolRoleCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class StudentBulkManagementTest extends TestCase
{
    use RefreshDatabase;

    private function academy(string $code): School
    {
        $school=School::create(['name'=>'Academie '.$code,'code'=>$code,
            'slug'=>strtolower($code),'country_code'=>'BE','is_active'=>true]);
        SchoolRoleCatalog::ensureFor($school);
        return $school;
    }

    private function member(School $school,string $role): User
    {
        $user=User::factory()->create(['is_active'=>true,'is_platform_admin'=>false]);
        $user->schools()->attach($school->id,['role'=>$role,'is_active'=>true]);
        return $user;
    }

    private function student(School $school,string $number): Student
    {
        return Student::create(['school_id'=>$school->id,'dko3_stamnummer'=>$number,
            'first_name'=>'Lina','last_name'=>'Voorbeeld','is_active'=>true]);
    }

    public function test_school_admin_can_soft_delete_and_restore_students_without_losing_school_years(): void
    {
        $school=$this->academy('SB-A');
        $admin=$this->member($school,'school_admin');
        $student=$this->student($school,'00999');
        StudentSchoolYear::create(['school_id'=>$school->id,'student_id'=>$student->id,
            'school_year'=>'2026-2027','status'=>'enrolled']);
        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id])
            ->get(route('school.students.index'))->assertOk()->assertSee('0 leerlingen geselecteerd')->assertSee('Kies een actie');

        $this->post(route('school.students.bulk'),[
            'student_ids'=>[$student->id],'action'=>'delete','confirm_delete'=>'1',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSoftDeleted('students',['id'=>$student->id]);
        $this->assertDatabaseHas('student_school_years',[
            'student_id'=>$student->id,'school_year'=>'2026-2027',
        ]);
        $this->get(route('school.students.index',['status'=>'deleted']))
            ->assertOk()->assertSee('00999')->assertSee('Leerlingen herstellen');
        $this->post(route('school.students.bulk'),[
            'student_ids'=>[$student->id],'action'=>'restore',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('students',['id'=>$student->id,'deleted_at'=>null]);
    }

    public function test_delete_needs_confirmation_and_cross_school_selection_is_rejected(): void
    {
        $a=$this->academy('SB-B');
        $b=$this->academy('SB-C');
        $admin=$this->member($a,'school_admin');
        $own=$this->student($a,'1001');
        $foreign=$this->student($b,'1002');
        $this->actingAs($admin)->withSession(['active_school_id'=>$a->id]);
        $this->post(route('school.students.bulk'),[
            'student_ids'=>[$own->id],'action'=>'delete',
        ])->assertSessionHasErrors();
        $this->post(route('school.students.bulk'),[
            'student_ids'=>[$own->id,$foreign->id],
            'action'=>'delete','confirm_delete'=>'1',
        ])->assertSessionHasErrors();
        $this->assertDatabaseHas('students',['id'=>$own->id,'deleted_at'=>null]);
        $this->assertDatabaseHas('students',['id'=>$foreign->id,'deleted_at'=>null]);
    }

    public function test_teacher_cannot_delete_students_and_platform_is_school_scoped(): void
    {
        $a=$this->academy('SB-D');
        $b=$this->academy('SB-E');
        $student=$this->student($a,'2001');
        $teacher=$this->member($a,'teacher');
        $this->actingAs($teacher)->withSession(['active_school_id'=>$a->id])
            ->post(route('school.students.bulk'),[
                'student_ids'=>[$student->id],'action'=>'delete','confirm_delete'=>'1',
            ])->assertForbidden();
        $platform=User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);
        $this->actingAs($platform)->post(route('platform.students.bulk',['school_id'=>$b->id]),[
            'student_ids'=>[$student->id],'action'=>'delete','confirm_delete'=>'1',
        ])->assertSessionHasErrors();
        $this->assertDatabaseHas('students',['id'=>$student->id,'deleted_at'=>null]);
    }

    public function test_base_student_import_does_not_recreate_soft_deleted_student(): void
    {
        $school=$this->academy('SB-F');
        $admin=$this->member($school,'school_admin');
        $student=$this->student($school,'00321');
        $student->delete();
        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id])
            ->post(route('school.students.preview'),[
                'school_year'=>'2026-2027',
                'file'=>UploadedFile::fake()->createWithContent('leerlingen.csv',
                    "stamnummer;naam;voornaam\n00321;Voorbeeld;Lina\n"),
            ])->assertSessionHasErrors();
        $this->assertSame(1,Student::withTrashed()->where('school_id',$school->id)->count());
    }
    public function test_student_list_supports_full_database_sorting_and_live_filter_controls(): void
    {
        $school=$this->academy('SB-SORT');
        $admin=$this->member($school,'school_admin');
        $this->student($school,'0009')->update(['first_name'=>'Zoë','last_name'=>'Zwaan']);
        $this->student($school,'0002')->update(['first_name'=>'Anna','last_name'=>'Aerts']);
        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id]);
        $this->get(route('school.students.index',[
            'sort'=>'number','direction'=>'desc',
        ]))->assertOk()->assertSee('id="st-student-results"', false)
          ->assertSee('data-sort="number"', false)->assertSeeInOrder(['0009','0002']);
        $this->get(route('school.students.index',['q'=>'Aerts']))
            ->assertOk()->assertSee('Aerts')->assertDontSee('value="0009"', false);
    }

}
