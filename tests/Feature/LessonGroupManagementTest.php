<?php

namespace Tests\Feature;

use App\Models\{School,User,Student,SchoolLocation,EducationDomain,EducationSubject,StudentSchoolYear,StudentSubjectEnrollment,StudentSubjectAssignment};
use App\Support\SchoolRoleCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LessonGroupManagementTest extends TestCase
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
        $domain=EducationDomain::create(['school_id'=>$school->id,'name'=>'Muziek','is_active'=>true]);
        $subject=EducationSubject::create(['school_id'=>$school->id,'education_domain_id'=>$domain->id,'name'=>'Muziekatelier','evaluation_type'=>'kcj','is_active'=>true]);
        $instrument=EducationSubject::create(['school_id'=>$school->id,'education_domain_id'=>$domain->id,'name'=>'Piano','evaluation_type'=>'icj','is_active'=>true]);
        $location=SchoolLocation::create(['school_id'=>$school->id,'name'=>'Vestiging '.$code,'is_active'=>true]);
        $assignments=[];
        foreach(['2.1','2.2','2.1'] as $i=>$grade){
            $student=Student::create(['school_id'=>$school->id,'dko3_stamnummer'=>(string)($i+1),'first_name'=>'Anna','last_name'=>'Leerling '.$code.' '.$i,'is_active'=>true]);
            $year=StudentSchoolYear::create(['school_id'=>$school->id,'student_id'=>$student->id,'school_year'=>'2026-2027','status'=>'enrolled']);
            $enrollment=StudentSubjectEnrollment::create(['school_id'=>$school->id,'student_school_year_id'=>$year->id,'education_subject_id'=>$i===2?$instrument->id:$subject->id,'grade'=>$grade,'study_year'=>$grade,'is_active'=>true]);
            $assignments[]=StudentSubjectAssignment::create(['school_id'=>$school->id,'student_subject_enrollment_id'=>$enrollment->id,'teacher_user_id'=>$teacher->id,'school_location_id'=>$location->id,'grade_code'=>$grade]);
        }
        return compact('school','admin','teacher','subject','instrument','location','assignments');
    }

    private function createGroup(array $a,string $name): int
    {
        $this->post(route('school.lesson-groups.store'),[
            'name'=>$name,'school_year'=>'2026-2027','education_subject_id'=>$a['subject']->id,
            'teacher_user_id'=>$a['teacher']->id,'school_location_id'=>$a['location']->id,
            'weekday'=>3,'starts_at'=>'15:00','ends_at'=>'16:00',
        ])->assertSessionHasNoErrors()->assertRedirect();
        return DB::table('lesson_groups')->where('school_id',$a['school']->id)->where('name',$name)->value('id');
    }

    public function test_add_student_search_move_create_and_personal_dossier_are_scoped(): void
    {
        $a=$this->fixture('ADD-A');$b=$this->fixture('ADD-B');
        $this->actingAs($a['admin'])->withSession(['active_school_id'=>$a['school']->id]);
        $g1=$this->createGroup($a,'Oude groep');$g2=$this->createGroup($a,'Nieuwe groep');
        $this->post(route('school.lesson-groups.roster',['group'=>$g1]),['assignment_ids'=>[$a['assignments'][0]->id],'confirm'=>1])->assertSessionHasNoErrors();
        $students=Student::where('school_id',$a['school']->id)->orderBy('id')->get();
        $url=route('school.lesson-groups.show',['group'=>$g2]);
        $this->get(route('school.lesson-groups.students.add',['group'=>$g2]))->assertRedirect($url.'?add_student=1#lg-add-student');
        $this->get($url)->assertOk()->assertSee('id="lg-add-student"',false)->assertViewHas('addOpen',false);
        $post=route('school.lesson-groups.students.store',['group'=>$g2]);
        $this->get($url.'?add_student=1&q=Leerling')->assertOk()->assertViewHas('addOpen',true)->assertSee('Leerling ADD-A 2')->assertDontSee('Leerling ADD-B');
        $plan=$this->get($url.'?student_id='.$students[0]->id)->assertOk()->assertSee('Oude groep')->viewData('plan');
        $payload=['student_id'=>$students[0]->id,'assignment_id'=>$a['assignments'][0]->id,'hash'=>$plan['hash'],'confirm'=>1];
        $this->post($post,$payload)->assertSessionHasErrors('move');
        $this->post($post,$payload+['move'=>1])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('lesson_group_members',['lesson_group_id'=>$g2,'student_subject_assignment_id'=>$a['assignments'][0]->id,'ended_at'=>null]);
        $this->assertNotNull(DB::table('lesson_group_members')->where('lesson_group_id',$g1)->value('ended_at'));
        $this->post($post,$payload+['move'=>1])->assertSessionHasErrors('student_id');
        \App\Models\EducationDomainGrade::firstOrCreate(['school_id'=>$a['school']->id,'education_domain_id'=>$a['subject']->education_domain_id,'grade_code'=>'2'],['label'=>'Tweede graad','years_youth'=>4,'years_adult'=>4,'is_active'=>true]);
        $plan=$this->get($url.'?student_id='.$students[2]->id)->assertOk()->assertSee('Geen passende actieve vaktoewijzing')->viewData('plan');
        $this->post($post,['student_id'=>$students[2]->id,'hash'=>$plan['hash'],'grade_code'=>'2.1','create_assignment'=>1,'confirm'=>1])->assertSessionHasNoErrors();
        $this->assertSame(2,\App\Support\TeachingAssignments::memberships($a['school'])->where('lg.id',$g2)->count());
        $this->post(route('school.lesson-groups.roster',['group'=>$g2]),['assignment_ids'=>[],'roster_hash'=>str_repeat('0',64),'confirm'=>1])->assertSessionHasErrors('assignment_ids');
        $this->assertSame(2,\App\Support\TeachingAssignments::memberships($a['school'])->where('lg.id',$g2)->count());
        $foreign=Student::where('school_id',$b['school']->id)->first();
        $this->get($url.'?student_id='.$foreign->id)->assertNotFound();
        $platform=User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);
        $this->actingAs($platform)->get(route('platform.lesson-groups.show',['school_id'=>$a['school']->id,'group'=>$g2,'add_student'=>1,'q'=>'Leerling']))->assertOk()->assertDontSee('Leerling ADD-B');
        $colleague=User::factory()->create(['first_name'=>'Andere','last_name'=>'Pianodocent','is_active'=>true,'is_platform_admin'=>false]);
        $a['school']->users()->attach($colleague->id,['role'=>'teacher','is_active'=>true]);
        $a['assignments'][2]->update(['teacher_user_id'=>$colleague->id]);
        $this->actingAs($a['teacher'])->withSession(['active_school_id'=>$a['school']->id]);
        $this->get($url)->assertForbidden();
        $this->get(route('school.my-teaching.index',['view'=>'students']))->assertOk()->assertSee('student_id='.$students[2]->id,false);
        $this->get(route('school.my-teaching.index',['student_id'=>$students[2]->id,'school_year'=>'2026-2027']))->assertOk()->assertSee('Piano')->assertSee('Andere Pianodocent')->assertSee('Muziekatelier')->assertSee('Nieuwe groep')->assertDontSee('>Bewerken<',false);
        $this->get(route('school.students.show',['student'=>$foreign->id]))->assertNotFound();
        $this->get(route('school.students.show',['student'=>$students[2]->id,'school_year'=>'2025-2026']))->assertForbidden();
        $outsider=User::factory()->create(['is_active'=>true,'is_platform_admin'=>false]);
        $a['school']->users()->attach($outsider->id,['role'=>'teacher','is_active'=>true]);
        $this->actingAs($outsider)->get(route('school.students.show',['student'=>$students[2]->id]))->assertForbidden();
        $this->actingAs($a['admin'])->get(route('school.teaching.preview',['user'=>$a['teacher']->id,'student_id'=>$students[2]->id]))->assertOk()->assertSee('Piano')->assertSee('Bekijken als');
    }

    public function test_source_group_repair_and_reset_are_school_year_scoped_and_explicit(): void
    {
        $a=$this->fixture('REPAIR-A');$b=$this->fixture('REPAIR-B');
        $school=$a['school'];$year='2026-2027';
        $lesson=DB::table('dko3_lessons')->insertGetId(['school_id'=>$school->id,'school_year'=>$year,'source_id'=>'101','school_location_id'=>$a['location']->id,'teacher_user_id'=>$a['teacher']->id,'name'=>'Atelier bron','schedule'=>'wo 15:00-16:00 (wekelijks)','room'=>'L1','created_at'=>now(),'updated_at'=>now()]);
        foreach(array_slice($a['assignments'],0,2) as $assignment) DB::table('dko3_lesson_assignments')->insert(['school_id'=>$school->id,'dko3_lesson_id'=>$lesson,'assignment_id'=>$assignment->id,'created_at'=>now(),'updated_at'=>now()]);
        $this->actingAs($a['admin'])->withSession(['active_school_id'=>$school->id]);
        $plan=$this->get(route('school.data-quality.repair',['school_year'=>$year]))->assertOk()->assertSee('Alle veilige koppelingen uitvoeren')->viewData('plan');
        $this->assertSame(2,$plan['safeCount']);
        $this->assertSame(2,$plan['missingCount']);
        $url=route('school.data-quality.repair.apply');
        $this->post($url,['school_year'=>$year,'hash'=>$plan['hash']])->assertSessionHasErrors('confirm');
        $this->post($url,['school_year'=>$year,'hash'=>$plan['hash'],'confirm'=>1])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('lesson_groups',1);
        $this->assertDatabaseCount('lesson_group_members',2);
        $this->post($url,['school_year'=>$year,'hash'=>$plan['hash'],'confirm'=>1])->assertSessionHasErrors('repair');
        $this->assertSame(0,app(\App\Support\Dko3GroupRepair::class)->inspect($school,$year)['missingCount']);
        DB::table('student_subject_assignment_events')->insert(['school_id'=>$school->id,'assignment_id'=>$a['assignments'][0]->id,'action'=>'created','created_at'=>now()]);
        $preview=$this->get(route('school.data-quality.reset',['school_year'=>$year]))->assertOk()->viewData('preview');
        $this->assertSame(3,$preview['counts']['student_subject_assignments']);
        $reset=route('school.data-quality.reset.execute');
        $this->post($reset,['school_year'=>$year,'hash'=>$preview['hash'],'confirm'=>'RESET'])->assertSessionHasErrors('backup');
        $this->actingAs($b['admin'])->withSession(['active_school_id'=>$b['school']->id])->post($reset,['school_id'=>$school->id,'school_year'=>$year,'hash'=>$preview['hash'],'backup'=>1,'confirm'=>'RESET'])->assertNotFound();
        $this->actingAs($a['teacher'])->withSession(['active_school_id'=>$school->id])->get(route('school.data-quality.repair'))->assertForbidden();
        $platform=User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);
        $this->actingAs($platform)->get(route('platform.data-quality.repair',['school_id'=>$school->id,'school_year'=>$year]))->assertOk();
        $this->post(route('platform.data-quality.reset.execute',['school_id'=>$school->id]),['school_year'=>$year,'hash'=>$preview['hash'],'backup'=>1,'confirm'=>'RESET'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('lesson_groups',0);
        $this->assertDatabaseCount('dko3_lessons',0);
        $this->assertDatabaseCount('student_subject_assignment_events',0);
        $this->assertDatabaseCount('student_subject_assignments',3);
        $this->assertDatabaseCount('students',6);
        $this->assertDatabaseCount('student_school_years',6);
        $this->assertDatabaseHas('education_subjects',['id'=>$a['subject']->id]);
    }

    public function test_simultaneous_source_lessons_are_recognized_but_unknown_times_are_not(): void
    {
        $rows=[
            ['student_id'=>1,'subject_id'=>2,'grade_code'=>'3.1','location_id'=>3,'teacher_id'=>4,'source'=>['lesson_id'=>'10','schedule'=>'wo 15:00-16:00 (wekelijks)','room'=>'A']],
            ['student_id'=>1,'subject_id'=>2,'grade_code'=>'3.1','location_id'=>3,'teacher_id'=>5,'source'=>['lesson_id'=>'11','schedule'=>'wo 15:00-16:00 (wekelijks)','room'=>'A']],
        ];
        $this->assertCount(1,\App\Support\Dko3CoTeaching::fromImport($rows));
        $rows[1]['source']['room']='B';$this->assertSame([],\App\Support\Dko3CoTeaching::fromImport($rows));
        $rows[1]['source']['room']='A';$rows[1]['source']['schedule']='onbekend';$this->assertSame([],\App\Support\Dko3CoTeaching::fromImport($rows));
    }

    private function simultaneousFixture(string $code): array
    {
        $a=$this->fixture($code);$school=$a['school'];$year='2026-2027';
        $second=User::factory()->create(['first_name'=>'Alex','last_name'=>'Mededocent','is_active'=>true,'is_platform_admin'=>false]);
        $school->users()->attach($second->id,['role'=>'teacher','is_active'=>true]);
        $rows=[];$pupils=[];
        foreach(array_slice($a['assignments'],0,2) as $assignment){
            $student=DB::table('student_subject_enrollments as e')->join('student_school_years as y','y.id','=','e.student_school_year_id')->where('e.id',$assignment->student_subject_enrollment_id)->value('y.student_id');
            $pupils[]=$student;
            StudentSubjectAssignment::create(['school_id'=>$school->id,'student_subject_enrollment_id'=>$assignment->student_subject_enrollment_id,'teacher_user_id'=>$second->id,'school_location_id'=>$a['location']->id,'grade_code'=>$assignment->grade_code]);
            foreach([[$a['teacher']->id,'101'],[$second->id,'102']] as [$teacher,$source]){
                $rows[]=['student_id'=>$student,'subject_id'=>$a['subject']->id,'grade_code'=>$assignment->grade_code,'teacher_id'=>$teacher,'location_id'=>$a['location']->id,
                    'source'=>['lesson_id'=>$source,'lesson_name'=>'Samen musiceren','schedule'=>'wo 15:00-16:00 (wekelijks)','room'=>'L1','teachers_regular'=>'','teachers_current'=>'']];
            }
        }
        return $a+compact('year','second','rows','pupils');
    }

    public function test_co_teaching_import_has_one_group_and_preserves_independent_teacher_access(): void
    {
        $a=$this->simultaneousFixture('CO-SHARED');$school=$a['school'];$year=$a['year'];
        $sync=app(\App\Support\Dko3LessonSynchronizer::class);
        $plan=$sync->plan($school,$year,$a['rows']);
        $this->assertSame(1,$plan['counts']['lesson_groups_new']);
        $this->assertCount(1,$plan['groupAliases']);
        $this->actingAs($a['admin'])->withSession(['active_school_id'=>$school->id]);
        DB::transaction(fn()=>$sync->commit($school,$year,$a['rows']));
        DB::transaction(fn()=>$sync->commit($school,$year,$a['rows']));
        $this->assertDatabaseCount('dko3_lessons',2);
        $this->assertDatabaseCount('lesson_groups',1);
        $this->assertDatabaseCount('lesson_group_source_aliases',1);
        $this->assertDatabaseCount('lesson_group_members',4);
        $group=DB::table('lesson_groups')->value('id');
        $this->assertSame(4,\App\Support\TeachingAssignments::memberships($school)->count());
        $list=$this->get(route('school.lesson-groups.index'))->assertOk()->assertSee('Mededocent');
        $this->assertSame(2,(int)$list->viewData('pupilCounts')->get($group));
        $this->get(route('school.lesson-groups.show',['group'=>$group]))->assertOk()->assertSee('Co-teaching');
        $dossier=$this->get(route('school.students.show',['student'=>$a['pupils'][0]]))->assertOk()->assertSee('Co-teaching')->assertSee('Mededocent');
        $this->assertCount(1,$dossier->viewData('timetable'));
        $this->assertSame(['kcj'],$dossier->viewData('timetable')->first()['evaluation_types']);
        foreach([$a['teacher'],$a['second']] as $teacher){
            $this->actingAs($teacher)->withSession(['active_school_id'=>$school->id]);
            $page=$this->get(route('school.my-teaching.index',['view'=>'groups','group_id'=>$group]))->assertOk();
            $this->assertCount(1,$page->viewData('groups'));
            $this->assertCount(2,$page->viewData('groupMembers'));
        }
        // A secondary teacher loses the shared membership if the actual source time changes.
        DB::table('dko3_lessons')->where('source_id','102')->update(['schedule'=>'wo 16:00-17:00 (wekelijks)']);
        $this->assertSame(2,\App\Support\TeachingAssignments::memberships($school)->count());
        $this->assertFalse(\App\Support\TeachingDelegations::personalGroups($school,$a['second'])->exists());
        $this->get(route('school.my-teaching.index',['view'=>'groups','group_id'=>$group]))->assertNotFound();
    }

    public function test_co_teaching_repair_creates_one_group_and_reset_removes_source_aliases(): void
    {
        $a=$this->simultaneousFixture('CO-REPAIR');$school=$a['school'];$year=$a['year'];
        foreach(collect($a['rows'])->groupBy('source.lesson_id') as $sourceId=>$rows){
            $row=$rows->first();
            $lesson=DB::table('dko3_lessons')->insertGetId(['school_id'=>$school->id,'school_year'=>$year,'source_id'=>(string)$sourceId,'school_location_id'=>$row['location_id'],'teacher_user_id'=>$row['teacher_id'],'name'=>'Samen musiceren','schedule'=>$row['source']['schedule'],'room'=>'L1','created_at'=>now(),'updated_at'=>now()]);
            foreach($rows as $row){
                $assignment=\App\Support\TeachingAssignments::base($school)->where('s.id',$row['student_id'])->where('v.id',$row['subject_id'])->where('a.teacher_user_id',$row['teacher_id'])->value('a.id');
                DB::table('dko3_lesson_assignments')->insert(['school_id'=>$school->id,'dko3_lesson_id'=>$lesson,'assignment_id'=>$assignment,'created_at'=>now(),'updated_at'=>now()]);
            }
        }
        $this->actingAs($a['admin'])->withSession(['active_school_id'=>$school->id]);
        $plan=$this->get(route('school.data-quality.repair',['school_year'=>$year]))->assertOk()->viewData('plan');
        $this->assertCount(1,$plan['items']);
        $this->assertSame(4,$plan['safeCount']);
        $this->post(route('school.data-quality.repair.apply'),['school_year'=>$year,'hash'=>$plan['hash'],'confirm'=>1])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('lesson_groups',1);
        $this->assertDatabaseCount('lesson_group_source_aliases',1);
        $this->assertSame(0,app(\App\Support\Dko3GroupRepair::class)->inspect($school,$year)['missingCount']);
        $preview=$this->get(route('school.data-quality.reset',['school_year'=>$year]))->assertOk()->viewData('preview');
        $this->assertSame(1,$preview['counts']['lesson_group_source_aliases']);
        $this->post(route('school.data-quality.reset.execute'),['school_year'=>$year,'hash'=>$preview['hash'],'confirm'=>'RESET','backup'=>1])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('lesson_group_source_aliases',0);
        $this->assertDatabaseCount('lesson_groups',0);
        $this->assertDatabaseCount('students',3);
    }

    public function test_confirmed_groups_can_split_matching_assignments_and_keep_history(): void
    {
        $a=$this->fixture('LG-A');
        $this->actingAs($a['admin'])->withSession(['active_school_id'=>$a['school']->id]);
        $this->get(route('school.lesson-groups.index'))->assertOk()->assertSee('Groepsvoorstellen')->assertSee('Muziekatelier')->assertDontSee('Piano');
        $this->get(route('school.lesson-groups.create'))->assertOk()->assertSee('Lesgroep toevoegen')->assertDontSee('Piano');
        $this->assertDatabaseCount('lesson_groups',0);
        $g1=$this->createGroup($a,'Atelier A');$g2=$this->createGroup($a,'Atelier B');
        $this->assertDatabaseCount('lesson_group_members',0);
        $url=fn($id)=>route('school.lesson-groups.roster',['group'=>$id]);
        $this->get(route('school.lesson-groups.show',['group'=>$g1]))->assertOk()->assertSee('Leerling toevoegen')->assertDontSee('Leerling LG-A 2');
        $this->get(route('school.lesson-groups.show',['group'=>$g1,'add_student'=>1,'q'=>'Leerling LG-A']))->assertOk()->assertSee('Leerling LG-A 0')->assertSee('Leerling LG-A 1')->assertSee('Leerling LG-A 2');
        $this->post($url($g1),['assignment_ids'=>[$a['assignments'][0]->id],'confirm'=>'1'])->assertSessionHasNoErrors();
        $this->post($url($g2),['assignment_ids'=>[$a['assignments'][0]->id],'confirm'=>'1'])->assertSessionHasErrors('assignment_ids');
        $this->post($url($g2),['assignment_ids'=>[$a['assignments'][2]->id],'confirm'=>'1'])->assertSessionHasErrors('assignment_ids');
        $this->post($url($g2),['assignment_ids'=>[$a['assignments'][1]->id],'confirm'=>'1'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('lesson_group_members',2);
        $this->post(route('school.assignments.bulk'),['assignment_ids'=>[$a['assignments'][0]->id],'action'=>'end','confirm'=>'1'])->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('lesson_group_members')->where('lesson_group_id',$g1)->value('ended_at'));
        $this->post(route('school.lesson-groups.archive',['group'=>$g2]),['confirm'=>'1'])->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('lesson_groups')->where('id',$g2)->value('archived_at'));
        $this->assertNull($a['assignments'][1]->fresh()->ended_at);
        $this->get(route('school.lesson-groups.index',['status'=>'archived']))->assertOk()->assertSee('Atelier B');
        $this->get(route('school.lesson-groups.show',['group'=>$g2]))->assertOk()->assertSee('Gearchiveerd');
    }

    public function test_groups_reject_cross_school_data_and_unprivileged_access(): void
    {
        $a=$this->fixture('LG-B');$b=$this->fixture('LG-C');
        $this->actingAs($a['admin'])->withSession(['active_school_id'=>$a['school']->id]);
        $id=$this->createGroup($a,'Atelier B');
        $this->post(route('school.lesson-groups.roster',['group'=>$id]),['assignment_ids'=>[$b['assignments'][0]->id],'confirm'=>'1'])->assertSessionHasErrors('assignment_ids');
        $this->actingAs($b['admin'])->withSession(['active_school_id'=>$b['school']->id])->get(route('school.lesson-groups.show',['group'=>$id]))->assertNotFound();
        $this->actingAs($a['teacher'])->withSession(['active_school_id'=>$a['school']->id])->get(route('school.lesson-groups.index'))->assertForbidden();
        $platform=User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);
        $this->actingAs($platform)->get(route('platform.lesson-groups.index',['school_id'=>$a['school']->id]))->assertOk()->assertSee('Atelier B');
        $this->get(route('platform.lesson-groups.show',['school_id'=>$b['school']->id,'group'=>$id]))->assertNotFound();
    }

    public function test_staff_teaching_overview_and_group_status_match_live_assignments(): void
    {
        $a=$this->fixture('LG-D');
        $b=$this->fixture('LG-E');
        $this->actingAs($a['admin'])->withSession(['active_school_id'=>$a['school']->id]);
        $this->get(route('school.members.index'))->assertOk()->assertSee('Lesopdracht');
        $url=route('school.staff-teaching.show',['user'=>$a['teacher']->id]);
        $this->get($url)->assertOk()->assertSee('2 KCJ-toewijzingen nog in te delen')->assertSee('Muziekatelier')->assertSee('Piano')
            ->assertDontSee('Vestiging LG-E');
        $this->get(route('school.staff-teaching.show',['user'=>$b['teacher']->id]))->assertNotFound();
        $g=$this->createGroup($a,'Atelier D');
        $this->post(route('school.lesson-groups.roster',['group'=>$g]),['assignment_ids'=>[$a['assignments'][0]->id],'confirm'=>'1'])->assertSessionHasNoErrors();
        $this->get($url)->assertOk()->assertSee('1 KCJ-toewijzingen nog in te delen')->assertSee('Atelier D');
        $this->get(route('school.assignments.index',['teacher_id'=>$a['teacher']->id,'group_status'=>'grouped']))
            ->assertOk()->assertSee('Leerling LG-D 0')->assertSee('Atelier D')->assertDontSee('Leerling LG-D 1');
        $this->get(route('school.assignments.index',['teacher_id'=>$a['teacher']->id,'group_status'=>'ungrouped']))
            ->assertOk()->assertSee('Leerling LG-D 1')->assertSee('Nog in te delen')->assertDontSee('Leerling LG-D 0');
        $this->get(route('school.lesson-groups.index',['teacher_id'=>$a['teacher']->id,'subject_id'=>$a['subject']->id,'location_id'=>$a['location']->id]))
            ->assertOk()->assertSee('Atelier D');
        $this->get(route('school.lesson-groups.index',['teacher_id'=>$b['teacher']->id]))->assertNotFound();

        // Simulate a stale group member whose subject/teacher/location no longer matches.
        $other=SchoolLocation::create(['school_id'=>$a['school']->id,'name'=>'Andere vestiging','is_active'=>true]);
        DB::table('lesson_groups')->where('id',$g)->update(['school_location_id'=>$other->id]);
        $this->get($url)->assertOk()->assertSee('2 KCJ-toewijzingen nog in te delen')
            ->assertSee('1 groepslidmaatschappen passen niet meer')->assertSee('1 te controleren');
        $this->get(route('school.assignments.index',['group_status'=>'grouped']))->assertOk()->assertSee('Geen vaktoewijzingen gevonden');
        $this->get(route('school.lesson-groups.index'))->assertOk()->assertSee('1 te controleren');
        $this->actingAs($a['teacher'])->withSession(['active_school_id'=>$a['school']->id])->get($url)->assertForbidden();
        $platform=User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);
        $this->actingAs($platform)->get(route('platform.staff-teaching.show',['user'=>$a['teacher']->id,'school_id'=>$a['school']->id]))
            ->assertOk()->assertSee('Atelier D')->assertDontSee('Vestiging LG-E');
        $this->get(route('platform.staff-teaching.show',['user'=>$a['teacher']->id,'school_id'=>$b['school']->id]))->assertNotFound();
        $b['school']->users()->attach($a['teacher']->id,['role'=>'teacher','is_active'=>true]);
        $this->get(route('platform.staff-teaching.show',['user'=>$a['teacher']->id]))->assertOk()->assertSee('Kies een academie');
    }

    public function test_my_teaching_and_preview_are_scoped_to_teacher_and_school(): void
    {
        $a=$this->fixture('MY-A');$b=$this->fixture('MY-B');
        $other=User::factory()->create(['first_name'=>'Andere','last_name'=>'Docent','is_active'=>true,'is_platform_admin'=>false]);
        $a['school']->users()->attach($other->id,['role'=>'teacher','is_active'=>true]);
        $a['assignments'][1]->update(['teacher_user_id'=>$other->id]);
        $this->actingAs($a['admin'])->withSession(['active_school_id'=>$a['school']->id]);
        $g=$this->createGroup($a,'Mijn atelier');
        $this->post(route('school.lesson-groups.roster',['group'=>$g]),['assignment_ids'=>[$a['assignments'][0]->id],'confirm'=>'1'])->assertSessionHasNoErrors();
        $otherGroup=$this->createGroup(array_replace($a,['teacher'=>$other]),'Ander atelier');
        $this->post(route('school.lesson-groups.roster',['group'=>$otherGroup]),['assignment_ids'=>[$a['assignments'][1]->id],'confirm'=>'1'])->assertSessionHasNoErrors();
        $mine=route('school.my-teaching.index',['view'=>'students']);
        $preview=route('school.teaching.preview',['user'=>$a['teacher']->id,'view'=>'students']);
        $this->get(route('school.staff-teaching.show',['user'=>$a['teacher']->id]))->assertOk()->assertSee('Bekijken als leerkracht');
        $this->get($preview)->assertOk()->assertSee('Bekijken als')->assertSee('Leerling MY-A 0')->assertSee('Leerling MY-A 2')
            ->assertDontSee('Leerling MY-A 1')->assertDontSee('Leerling MY-B 0');
        $this->assertAuthenticatedAs($a['admin']);
        $this->assertDatabaseHas('access_audit_events',['actor_id'=>$a['admin']->id,'subject_user_id'=>$a['teacher']->id,'school_id'=>$a['school']->id,'action'=>'teaching.preview.viewed']);
        $this->get(route('school.teaching.preview',['user'=>$b['teacher']->id]))->assertNotFound();
        $this->get(route('school.teaching.preview',['user'=>$a['teacher']->id,'view'=>'groups','group_id'=>$otherGroup]))->assertNotFound();
        $this->actingAs($a['teacher'])->withSession(['active_school_id'=>$a['school']->id]);
        $this->get(route('dashboard'))->assertOk()->assertSee('Mijn onderwijs')->assertSee('Mijn atelier')->assertDontSee('Ander atelier');
        $this->get($mine)->assertOk()->assertSee('Leerling MY-A 0')->assertSee('Leerling MY-A 2')->assertDontSee('Leerling MY-A 1')->assertDontSee('Leerling MY-B 0');
        $this->get(route('school.my-teaching.index',['view'=>'students','teacher_id'=>$other->id,'school_id'=>$b['school']->id]))
            ->assertOk()->assertDontSee('Leerling MY-A 1')->assertDontSee('Leerling MY-B 0');
        $this->get(route('school.my-teaching.index',['view'=>'groups','group_id'=>$g]))->assertOk()->assertSee('Leerling MY-A 0')->assertDontSee('Leerling MY-A 1');
        $this->get(route('school.my-teaching.index',['view'=>'groups','group_id'=>$otherGroup]))->assertNotFound();
        $this->get($preview)->assertForbidden();
        $this->get(route('school.students.index'))->assertRedirect($mine);
        $this->get(route('school.assignments.index'))->assertForbidden();
        $a['assignments'][2]->update(['ended_at'=>now()]);
        $this->get($mine)->assertOk()->assertDontSee('Leerling MY-A 2');
        $platform=User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);
        $this->actingAs($platform)->get(route('platform.teaching.preview',['user'=>$a['teacher']->id,'school_id'=>$a['school']->id,'view'=>'students']))
            ->assertOk()->assertSee('Leerling MY-A 0')->assertDontSee('Leerling MY-A 1');
        $this->assertAuthenticatedAs($platform);
        $this->get(route('platform.teaching.preview',['user'=>$a['teacher']->id,'school_id'=>$b['school']->id]))->assertNotFound();
    }

    public function test_teacher_preview_respects_individual_rights_and_inactive_memberships(): void
    {
        $a=$this->fixture('MY-C');
        $this->actingAs($a['admin'])->withSession(['active_school_id'=>$a['school']->id]);
        $url=route('school.teaching.preview',['user'=>$a['teacher']->id]);
        DB::table('school_user_permissions')->insert([
            'school_id'=>$a['school']->id,'user_id'=>$a['teacher']->id,'permission'=>'students.view','allowed'=>false,'created_at'=>now(),'updated_at'=>now(),
        ]);
        $this->get($url)->assertOk()->assertDontSee('Mijn leerlingen')->assertDontSee('Unieke leerlingen');
        $this->get(route('school.teaching.preview',['user'=>$a['teacher']->id,'view'=>'students']))->assertForbidden();
        $a['school']->users()->updateExistingPivot($a['teacher']->id,['is_active'=>false]);
        $this->get($url)->assertForbidden();
        $a['school']->users()->updateExistingPivot($a['teacher']->id,['is_active'=>true,'dko3_hidden_at'=>now()]);
        $this->get($url)->assertForbidden();
    }

    public function test_teacher_and_staff_selectors_are_admin_only_and_tenant_scoped(): void
    {
        $a=$this->fixture('SEL-A');$b=$this->fixture('SEL-B');
        $inactive=User::factory()->create(['first_name'=>'Inactieve','last_name'=>'Proefdocent','is_active'=>false]);
        $a['school']->users()->attach($inactive->id,['role'=>'teacher','is_active'=>true]);
        $this->actingAs($a['admin'])->withSession(['active_school_id'=>$a['school']->id]);
        $this->get(route('dashboard'))->assertOk()->assertSee('Inloggen als')->assertSee('Lesopdrachten');
        $this->get(route('school.teaching.choose'))->assertOk()->assertSee('Docent SEL-A')->assertDontSee('Docent SEL-B')->assertDontSee('Proefdocent');
        $this->get(route('school.teaching.choose',['school_id'=>$b['school']->id]))->assertNotFound();
        $this->get(route('school.teaching.choose',['teacher_id'=>$b['teacher']->id]))->assertNotFound();
        $this->get(route('school.teaching.choose',['teacher_id'=>$inactive->id]))->assertForbidden();
        $this->get(route('school.teaching.choose',['teacher_id'=>$a['teacher']->id]))
            ->assertRedirect(route('school.teaching.preview',['user'=>$a['teacher']->id]));
        $this->get(route('school.staff-teaching.index'))->assertOk()->assertSee('Proefdocent')->assertDontSee('Docent SEL-B');
        $this->get(route('school.staff-teaching.index',['teacher_id'=>$a['teacher']->id]))
            ->assertRedirect(route('school.staff-teaching.show',['user'=>$a['teacher']->id]));
        $this->get(route('school.staff-teaching.index',['school_id'=>$b['school']->id]))->assertNotFound();
        $this->actingAs($a['teacher'])->withSession(['active_school_id'=>$a['school']->id]);
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Inloggen als')->assertDontSee('Lesopdrachten');
        $this->get(route('school.teaching.choose'))->assertForbidden();
        $this->get(route('school.staff-teaching.index'))->assertForbidden();
        $platform=User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);
        $this->actingAs($platform)->get(route('platform.teaching.choose'))->assertOk()->assertSee('Academie SEL-A')->assertSee('Academie SEL-B');
        $this->get(route('platform.teaching.choose',['school_id'=>$b['school']->id]))->assertOk()->assertSee('Docent SEL-B')->assertDontSee('Docent SEL-A');
        $this->get(route('platform.teaching.choose',['school_id'=>$b['school']->id,'teacher_id'=>$a['teacher']->id]))->assertNotFound();
        $this->get(route('platform.staff-teaching.index',['school_id'=>$a['school']->id,'teacher_id'=>$a['teacher']->id]))
            ->assertRedirect(route('platform.staff-teaching.show',['user'=>$a['teacher']->id,'school_id'=>$a['school']->id]));
        $this->assertAuthenticatedAs($platform);
    }

    public function test_preview_dropdown_json_only_exposes_eligible_teachers_in_authorized_school(): void
    {
        $a=$this->fixture('POP-A');$b=$this->fixture('POP-B');
        $inactive=User::factory()->create(['first_name'=>'Inactief','last_name'=>'Voorbeeld','is_active'=>false]);
        $a['school']->users()->attach($inactive->id,['role'=>'teacher','is_active'=>true]);
        $hidden=User::factory()->create(['first_name'=>'Verborgen','last_name'=>'Voorbeeld','is_active'=>true]);
        $a['school']->users()->attach($hidden->id,['role'=>'teacher','is_active'=>true,'dko3_hidden_at'=>now()]);
        $this->actingAs($a['admin'])->withSession(['active_school_id'=>$a['school']->id]);
        $this->get(route('dashboard'))->assertOk()->assertSee('tpd-trigger')->assertSee('tpd-teacher-search')->assertSee('data-preview-endpoint',false);
        $url=route('school.teaching.choose');
        $this->getJson($url)->assertOk()->assertJsonCount(1,'schools')->assertJsonCount(1,'teachers')
            ->assertJsonPath('school_id',$a['school']->id)->assertJsonPath('teachers.0.id',$a['teacher']->id)
            ->assertJsonPath('teachers.0.url',route('school.teaching.preview',['user'=>$a['teacher']->id]))
            ->assertJsonMissing(['id'=>$b['teacher']->id]);
        $this->getJson(route('school.teaching.choose',['school_id'=>$b['school']->id]))->assertNotFound();
        $this->actingAs($a['teacher'])->withSession(['active_school_id'=>$a['school']->id]);
        $this->getJson($url)->assertForbidden();
        $this->get(route('dashboard'))->assertOk()->assertDontSee('data-preview-endpoint=',false);
        $platform=User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);
        $this->actingAs($platform)->getJson(route('platform.teaching.choose'))->assertOk()
            ->assertJsonCount(2,'schools')->assertJsonPath('school_id',null)->assertJsonCount(0,'teachers');
        $this->getJson(route('platform.teaching.choose',['school_id'=>$b['school']->id]))->assertOk()
            ->assertJsonCount(1,'teachers')->assertJsonPath('teachers.0.id',$b['teacher']->id)
            ->assertJsonPath('teachers.0.url',route('platform.teaching.preview',['user'=>$b['teacher']->id,'school_id'=>$b['school']->id]));
        $this->assertAuthenticatedAs($platform);
    }

    public function test_data_quality_reports_current_school_year_and_actionable_inconsistencies(): void
    {
        $a=$this->fixture('DQ-A');$b=$this->fixture('DQ-B');
        $school=$a['school'];$subject=$a['subject'];
        \App\Models\EducationDomainGrade::create(['school_id'=>$school->id,'education_domain_id'=>$subject->education_domain_id,
            'grade_code'=>'2','label'=>'Tweede graad','years_youth'=>4,'years_adult'=>4,'is_active'=>true]);
        $p=Student::create(['school_id'=>$school->id,'dko3_stamnummer'=>'DQ-EMPTY','first_name'=>'Zonder','last_name'=>'Vak DQ-A','is_active'=>true]);
        StudentSchoolYear::create(['school_id'=>$school->id,'student_id'=>$p->id,'school_year'=>'2026-2027','status'=>'enrolled']);
        $this->actingAs($a['admin'])->withSession(['active_school_id'=>$school->id]);
        $studentId=DB::table('student_school_years as y')->join('student_subject_enrollments as e','e.student_school_year_id','=','y.id')->where('e.id',$a['assignments'][0]->student_subject_enrollment_id)->value('y.student_id');
        $assignmentsPage=$this->get(route('school.assignments.index'))->assertOk()
            ->assertSee(route('school.students.show',['student'=>$studentId,'school_year'=>'2026-2027']),false);
        $assignmentsPage->assertDontSee(route('school.students.edit',['student'=>$studentId]),false)
            ->assertSeeInOrder(['href="'.route('school.lesson-groups.index').'"','href="'.route('school.assignments.index').'"'],false)
            ->assertDontSee('BINNENKORT');
        $g=$this->createGroup($a,'Atelier DQ-A');
        $empty=$this->createGroup($a,'Lege groep DQ-A');
        $this->post(route('school.lesson-groups.roster',['group'=>$g]),['assignment_ids'=>[$a['assignments'][0]->id],'confirm'=>'1'])->assertSessionHasNoErrors();
        $this->get(route('school.lesson-groups.show',['group'=>$g]))->assertOk()->assertSee(route('school.students.show',['student'=>$studentId,'school_year'=>'2026-2027']),false);
        $url=route('school.data-quality.index');
        $report=fn()=> $this->get($url)->assertOk()->viewData('report');
        $before=$report();
        $this->assertSame(4,$before['students']);
        $this->assertSame(3,$before['assignments']);
        $this->assertCount(1,$before['results']['no_assignment']);
        $this->assertCount(1,$before['results']['ungrouped']);
        $this->assertCount(1,$before['results']['empty_groups']);
        $this->assertCount(2,$before['results']['goals']);
        $this->assertCount(0,$before['results']['invalid_memberships']);
        $this->get(route('school.data-quality.index',['check'=>'no_assignment']))->assertOk()->assertSee('Vak DQ-A')->assertSee(route('school.students.show',['school_year'=>'2026-2027','student'=>$p->id]),false)->assertDontSee('DQ-B');
        $this->get(route('school.data-quality.index',['check'=>'ungrouped','q'=>'DQ-A 1']))->assertOk()->assertSee('Leerling DQ-A 1')->assertDontSee('Leerling DQ-A 0');
        $competency=\App\Models\CoreCompetency::create(['school_id'=>$school->id,'code'=>'DQ','name'=>'Controle','is_active'=>true]);
        \App\Models\LearningGoal::create(['school_id'=>$school->id,'core_competency_id'=>$competency->id,'description'=>'Algemeen doel','is_active'=>true]);
        $this->assertCount(0,$report()['results']['goals']);
        $competency->update(['is_active'=>false]);
        $this->assertCount(2,$report()['results']['goals']);
        // Two matching group memberships are an inconsistency, not two pupils.
        DB::table('lesson_group_members')->insert(['school_id'=>$school->id,'lesson_group_id'=>$empty,'student_subject_assignment_id'=>$a['assignments'][0]->id,'created_at'=>now(),'updated_at'=>now()]);
        $this->assertCount(1,$report()['results']['multiple_groups']);
        $other=SchoolLocation::create(['school_id'=>$school->id,'name'=>'Andere DQ-A','is_active'=>true]);
        DB::table('lesson_groups')->where('id',$empty)->update(['school_location_id'=>$other->id]);
        $this->assertCount(1,$report()['results']['invalid_memberships']);
        $this->assertCount(0,$report()['results']['multiple_groups']);
        $a['assignments'][1]->update(['grade_code'=>'2.9']);
        $this->assertCount(1,$report()['results']['grade']);
        $a['teacher']->update(['is_active'=>false]);
        $after=$report();
        $this->assertCount(3,$after['results']['teacher_unavailable']);
        $this->assertCount(2,$after['results']['invalid_memberships']);
        $this->assertCount(0,$after['results']['ungrouped']);
        $this->assertDatabaseCount('lesson_group_members',2);
        $this->assertDatabaseHas('lesson_group_members',['lesson_group_id'=>$empty,'ended_at'=>null]);
        $this->get(route('school.data-quality.index',['school_id'=>$b['school']->id]))->assertNotFound();
        $this->get(route('school.data-quality.index',['school_year'=>'2025-2026']))->assertNotFound();
        $this->actingAs($b['teacher'])->withSession(['active_school_id'=>$b['school']->id])->get($url)->assertForbidden();
        $platform=User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);
        $this->actingAs($platform)->get(route('platform.data-quality.index',['school_id'=>$b['school']->id,'check'=>'ungrouped']))
            ->assertOk()->assertSee('Leerling DQ-B 0')->assertDontSee('Leerling DQ-A 0');
    }

    public function test_admin_dashboard_education_summary_matches_active_assignments_and_school_scope(): void
    {
        $a=$this->fixture('DASH-A');$b=$this->fixture('DASH-B');
        $this->actingAs($a['admin'])->withSession(['active_school_id'=>$a['school']->id]);
        $g=$this->createGroup($a,'Atelier DASH-A');
        $this->post(route('school.lesson-groups.roster',['group'=>$g]),['assignment_ids'=>[$a['assignments'][0]->id],'confirm'=>'1'])->assertSessionHasNoErrors();
        $response=$this->get(route('dashboard'))->assertOk()->assertSee('Snelle gegevenscontrole')->assertSee('Vestiging DASH-A')->assertDontSee('Vestiging DASH-B');
        $data=$response->viewData('education');
        $this->assertSame('2026-2027',$data['year']);
        $this->assertSame(3,$data['enrolled']);
        $this->assertSame(3,$data['assignments']);
        $this->assertSame(1,$data['icj']);
        $this->assertSame(2,$data['kcj']);
        $this->assertSame(1,$data['groups']);
        $this->assertSame(1,$data['ungrouped']);
        $this->assertSame(0,$data['empty_groups']);
        $this->assertSame(3,(int)$data['domains']->first()->students);
        $this->assertSame(0,$data['source_lessons']);
        $lesson=DB::table('dko3_lessons')->insertGetId(['school_id'=>$a['school']->id,'school_year'=>'2026-2027','source_id'=>'DASH-101','school_location_id'=>$a['location']->id,'teacher_user_id'=>$a['teacher']->id,'name'=>'Atelier','schedule'=>'wo 15:00-16:00 (wekelijks)','room'=>'L1','created_at'=>now(),'updated_at'=>now()]);
        DB::table('dko3_lesson_assignments')->insert(['school_id'=>$a['school']->id,'dko3_lesson_id'=>$lesson,'assignment_id'=>$a['assignments'][0]->id,'created_at'=>now(),'updated_at'=>now()]);
        $summary=$this->get(route('dashboard'))->assertOk()->assertSee('DKO3-lessen en roosters')->assertSee('Lesmomenten per weekdag')->viewData('education');
        $this->assertSame(1,$summary['source_lessons']);
        $this->assertSame(1,$summary['scheduled_assignments']);
        $this->assertSame(1,$summary['weekdays'][3]);
        $studentsMenu=$this->get(route('school.students.index'))->assertOk();
        $staffMenu=$this->get(route('school.members.index'))->assertOk();
        $this->assertMatchesRegularExpression('/<details\\b[^>]*data-nav-section="students"[^>]*\\sopen(?:\\s|=|>)/',$studentsMenu->getContent());
        $this->assertMatchesRegularExpression('/<details\\b[^>]*data-nav-section="personnel"[^>]*\\sopen(?:\\s|=|>)/',$staffMenu->getContent());
        $a['assignments'][2]->update(['ended_at'=>now()]);
        $data=$this->get(route('dashboard'))->assertOk()->viewData('education');
        $this->assertSame(2,$data['assignments']);
        $this->assertSame(1,$data['no_assignment']);
        $this->actingAs($a['teacher'])->get(route('dashboard'))->assertOk()->assertSee('Mijn onderwijs')->assertDontSee('Snelle gegevenscontrole');
        $this->get(route('platform.dashboard'))->assertForbidden();
        $platform=User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);
        $this->actingAs($platform)->get(route('platform.dashboard'))->assertOk()->assertSee('Technische werking')->assertSee('Academie DASH-A')->assertSee('Academie DASH-B');
        $b['school']->update(['is_active'=>false]);
        $response=$this->get(route('platform.dashboard'))->assertOk();
        $this->assertSame(3,$response->viewData('stats')['students_active']);
        $this->assertSame(1,$response->viewData('stats')['schools_active']);
        $this->assertSame(1,$response->viewData('educationBySchool')->count());
        $this->assertSame(1,$response->viewData('educationBySchool')->get($a['school']->id)['source_lessons']);
    }

    public function test_staff_teaching_directory_summarizes_and_filters_school_assignments(): void
    {
        $a=$this->fixture('DIR-A');$b=$this->fixture('DIR-B');
        $this->actingAs($a['admin'])->withSession(['active_school_id'=>$a['school']->id]);
        $g=$this->createGroup($a,'Atelier DIR-A');
        $this->post(route('school.lesson-groups.roster',['group'=>$g]),['assignment_ids'=>[$a['assignments'][0]->id],'confirm'=>'1'])->assertSessionHasNoErrors();
        $url=route('school.staff-teaching.index');
        $response=$this->get($url)->assertOk()->assertSee('Docent DIR-A')->assertSee('Muziekatelier')->assertSee('Piano')->assertDontSee('Docent DIR-B');
        $row=$response->viewData('rows')->getCollection()->first();
        $this->assertSame($a['teacher']->id,$row['person']->id);
        $this->assertSame(3,$row['students']);
        $this->assertSame(1,$row['icj']);
        $this->assertSame(2,$row['kcj']);
        $this->assertSame('icj',$row['subjects']->firstWhere('subject_name','Piano')->evaluation_type);
        $this->assertSame('kcj',$row['subjects']->firstWhere('subject_name','Muziekatelier')->evaluation_type);
        $this->assertSame(1,$row['groups']);
        $this->assertSame(1,$row['pending']);
        $this->assertSame(1,$response->viewData('stats')['teaching']);
        $this->get(route('school.staff-teaching.index',['status'=>'attention']))->assertOk()->assertSee('Docent DIR-A');
        $this->get(route('school.staff-teaching.index',['status'=>'without']))->assertOk()->assertDontSee('Docent DIR-A');
        $this->get(route('school.staff-teaching.index',['subject_id'=>$a['instrument']->id,'location_id'=>$a['location']->id]))->assertOk()->assertSee('Docent DIR-A');
        $this->get(route('school.staff-teaching.index',['subject_id'=>$a['instrument']->id,'location_id'=>$b['location']->id]))->assertOk()->assertDontSee('Docent DIR-A');
        $this->get(route('school.staff-teaching.index',['q'=>'niet-bestaande-naam']))->assertOk()->assertSee('Geen personeelsleden gevonden');
        $this->get(route('school.staff-teaching.index',['school_id'=>$b['school']->id]))->assertNotFound();
        $this->actingAs($a['teacher'])->get($url)->assertForbidden();
        $platform=User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);
        $this->actingAs($platform)->get(route('platform.staff-teaching.index',['school_id'=>$b['school']->id]))
            ->assertOk()->assertSee('Docent DIR-B')->assertDontSee('Docent DIR-A');
    }

    public function test_delegations_are_dated_scoped_and_do_not_change_original_lessons(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-04 10:00:00','Europe/Brussels'));
        $a=$this->fixture('DEL-A');$b=$this->fixture('DEL-B');
        $sub=User::factory()->create(['first_name'=>'Vervanger','last_name'=>'DEL-A','is_active'=>true]);
        $co=User::factory()->create(['first_name'=>'Collega','last_name'=>'DEL-A','is_active'=>true]);
        foreach([$sub,$co] as $u)$a['school']->users()->attach($u->id,['role'=>'teacher','is_active'=>true]);
        $this->actingAs($a['admin'])->withSession(['active_school_id'=>$a['school']->id]);
        $g=$this->createGroup($a,'Atelier DEL-A');
        $other=$this->createGroup($a,'Ander atelier DEL-A');
        $this->post(route('school.lesson-groups.roster',['group'=>$g]),['assignment_ids'=>[$a['assignments'][0]->id],'confirm'=>'1'])->assertSessionHasNoErrors();
        $this->post(route('school.lesson-groups.roster',['group'=>$other]),['assignment_ids'=>[$a['assignments'][1]->id],'confirm'=>'1'])->assertSessionHasNoErrors();
        $index=route('school.delegations.index');$store=route('school.delegations.store');
        $this->get($index)->assertOk()->assertSee('Vervangingen en co-teaching');
        $this->get(route('school.delegations.create',['group_id'=>$g]))->assertOk()->assertSee('Atelier DEL-A')->assertSee('Vervanger DEL-A')->assertDontSee('Docent DEL-B');
        $data=['school_year'=>'2026-2027','original_user_id'=>$a['teacher']->id,'delegate_user_id'=>$sub->id,'kind'=>'replacement',
            'scope'=>'groups','group_ids'=>[$g],'starts_on'=>'2026-12-05','ends_on'=>'2026-12-10','confirm'=>'1'];
        $this->post($store,$data)->assertSessionHasNoErrors()->assertRedirect();
        $this->post($store,array_replace($data,['delegate_user_id'=>$co->id]))->assertSessionHasErrors('starts_on');
        $this->post($store,array_replace($data,['delegate_user_id'=>$co->id,'kind'=>'co_teaching']))->assertSessionHasNoErrors();
        $this->post($store,array_replace($data,['delegate_user_id'=>$b['teacher']->id]))->assertNotFound();
        $this->post($store,array_replace($data,['original_user_id'=>$co->id]))->assertNotFound();
        $this->post($store,array_replace($data,['original_user_id'=>$sub->id]))->assertSessionHasErrors('delegate_user_id');
        $this->post($store,array_replace($data,['ends_on'=>'2027-09-01']))->assertSessionHasErrors('starts_on');
        $individual=array_diff_key($data,['group_ids'=>true]);
        $individual=array_replace($individual,['scope'=>'assignments','assignment_ids'=>[$a['assignments'][2]->id],'starts_on'=>'2026-12-04']);
        $this->post($store,$individual)->assertSessionHasNoErrors();
        $this->post($store,array_replace($individual,['assignment_ids'=>[$a['assignments'][1]->id]]))->assertNotFound();
        $this->post($store,array_replace($individual,['assignment_ids'=>[$b['assignments'][2]->id]]))->assertNotFound();
        $this->assertDatabaseCount('teaching_delegations',3);
        $this->assertDatabaseCount('student_subject_assignments',6);
        $this->assertDatabaseHas('lesson_groups',['id'=>$g,'teacher_user_id'=>$a['teacher']->id]);
        $mine=route('school.my-teaching.index',['view'=>'students']);
        $groupUrl=route('school.my-teaching.index',['view'=>'groups','group_id'=>$g]);
        $this->actingAs($sub)->withSession(['active_school_id'=>$a['school']->id]);
        $this->get($mine)->assertOk()->assertSee('Leerling DEL-A 2')->assertDontSee('Leerling DEL-A 0');
        $this->get($groupUrl)->assertNotFound();
        $this->get($index)->assertForbidden();$this->post($store,$data)->assertForbidden();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-05 12:00:00','Europe/Brussels'));
        $this->get($mine)->assertOk()->assertSee('Leerling DEL-A 0')->assertSee('Leerling DEL-A 2')->assertDontSee('Leerling DEL-A 1')->assertDontSee('DEL-B');
        $this->get($groupUrl)->assertOk()->assertSee('Leerling DEL-A 0')->assertDontSee('Leerling DEL-A 1');
        $this->get(route('school.my-teaching.index',['view'=>'groups','group_id'=>$other]))->assertNotFound();
        $this->actingAs($co)->get($groupUrl)->assertOk()->assertSee('Leerling DEL-A 0');
        $this->actingAs($a['teacher'])->get($mine)->assertOk()->assertSee('Leerling DEL-A 0')->assertSee('Leerling DEL-A 1')->assertSee('Leerling DEL-A 2');
        $this->actingAs($a['admin'])->get(route('school.teaching.preview',['user'=>$sub->id,'view'=>'students']))->assertOk()->assertSee('Leerling DEL-A 0');
        $this->assertAuthenticatedAs($a['admin']);
        $groupGrant=DB::table('teaching_delegations')->where('delegate_user_id',$sub->id)->where('group_id',$g)->value('id');
        $this->post(route('school.delegations.revoke',['delegation'=>$groupGrant]),['confirm'=>'1'])->assertSessionHasNoErrors();
        $this->actingAs($sub)->get($groupUrl)->assertNotFound();
        $this->get($mine)->assertOk()->assertSee('Leerling DEL-A 2')->assertDontSee('Leerling DEL-A 0');
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-11 00:01:00','Europe/Brussels'));
        $this->get($mine)->assertOk()->assertDontSee('Leerling DEL-A 2');
        $this->actingAs($co)->get($groupUrl)->assertNotFound();
        $this->assertDatabaseCount('teaching_delegations',3);
        $this->travelBack();
    }

    public function test_delegation_permissions_and_source_termination_revoke_access(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-04 10:00:00','Europe/Brussels'));
        $a=$this->fixture('REV-A');$b=$this->fixture('REV-B');
        $sub=User::factory()->create(['is_active'=>true]);
        $a['school']->users()->attach($sub->id,['role'=>'teacher','is_active'=>true]);
        $this->actingAs($a['admin'])->withSession(['active_school_id'=>$a['school']->id]);
        $g=$this->createGroup($a,'Atelier REV-A');
        $this->post(route('school.lesson-groups.roster',['group'=>$g]),['assignment_ids'=>[$a['assignments'][0]->id],'confirm'=>'1'])->assertSessionHasNoErrors();
        $base=['school_year'=>'2026-2027','original_user_id'=>$a['teacher']->id,'delegate_user_id'=>$sub->id,'kind'=>'co_teaching','starts_on'=>'2026-12-04','ends_on'=>'2027-08-31','confirm'=>'1'];
        $this->post(route('school.delegations.store'),$base+['scope'=>'groups','group_ids'=>[$g]])->assertSessionHasNoErrors();
        $this->post(route('school.delegations.store'),$base+['scope'=>'assignments','assignment_ids'=>[$a['assignments'][2]->id]])->assertSessionHasNoErrors();
        $mine=route('school.my-teaching.index',['view'=>'students']);
        $this->actingAs($sub)->get($mine)->assertOk()->assertSee('Leerling REV-A 0')->assertSee('Leerling REV-A 2');
        DB::table('school_user_permissions')->insert(['school_id'=>$a['school']->id,'user_id'=>$sub->id,'permission'=>'groups.view','allowed'=>false,'created_at'=>now(),'updated_at'=>now()]);
        $this->get($mine)->assertOk()->assertDontSee('Leerling REV-A 0')->assertSee('Leerling REV-A 2');
        DB::table('school_user_permissions')->where('school_id',$a['school']->id)->where('user_id',$sub->id)->delete();
        $this->actingAs($a['admin'])->post(route('school.lesson-groups.archive',['group'=>$g]),['confirm'=>'1'])->assertSessionHasNoErrors();
        $this->post(route('school.assignments.bulk'),['assignment_ids'=>[$a['assignments'][2]->id],'action'=>'end','confirm'=>'1'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('teaching_delegations',['group_id'=>$g,'revoke_reason'=>'group_archived']);
        $this->assertDatabaseHas('teaching_delegations',['assignment_id'=>$a['assignments'][2]->id,'revoke_reason'=>'assignment_ended']);
        $this->actingAs($sub)->get($mine)->assertOk()->assertDontSee('Leerling REV-A 0')->assertDontSee('Leerling REV-A 2');
        $this->actingAs($b['admin'])->withSession(['active_school_id'=>$b['school']->id])->get(route('school.delegations.index',['school_id'=>$a['school']->id]))->assertNotFound();
        $platform=User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);
        $this->actingAs($platform)->get(route('platform.delegations.index',['school_id'=>$a['school']->id]))->assertOk()->assertSee('Atelier REV-A');
        $this->post(route('platform.delegations.store'),$base+['scope'=>'groups','group_ids'=>[$g]])->assertSessionHasErrors('school_id');
        $this->travelBack();
    }

    public function test_lesson_group_sorting_defaults_to_subject_and_supports_counts(): void
    {
        $a=$this->fixture('SORT-LG');
        $this->actingAs($a['admin'])->withSession(['active_school_id'=>$a['school']->id]);
        $one=$this->createGroup($a,'AAA groep');
        $two=$this->createGroup($a,'ZZZ groep');
        $subject=EducationSubject::create(['school_id'=>$a['school']->id,'education_domain_id'=>$a['subject']->education_domain_id,'name'=>'Atelier','evaluation_type'=>'kcj','is_active'=>true]);
        DB::table('lesson_groups')->where('id',$two)->update(['education_subject_id'=>$subject->id]);
        $this->post(route('school.lesson-groups.roster',['group'=>$one]),['assignment_ids'=>[$a['assignments'][0]->id],'confirm'=>'1'])->assertSessionHasNoErrors();
        $ids=fn($params)=>$this->get(route('school.lesson-groups.index',$params))->assertOk()->viewData('groups')->pluck('id')->all();
        $this->assertSame([$two,$one],$ids([]));
        $this->assertSame([$one,$two],$ids(['sort'=>'name','direction'=>'asc']));
        $this->assertSame([$one,$two],$ids(['sort'=>'count','direction'=>'desc']));
        $this->assertSame([$two,$one],$ids(['sort'=>'count','direction'=>'asc']));
        $this->assertSame([$one],$ids(['sort'=>'count','subject_id'=>$a['subject']->id]));
        $platform=User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);
        $this->actingAs($platform)->get(route('platform.lesson-groups.index',['school_id'=>$a['school']->id,'sort'=>'subject','direction'=>'desc']))
            ->assertOk()->assertSeeInOrder(['AAA groep','ZZZ groep']);
    }
}
