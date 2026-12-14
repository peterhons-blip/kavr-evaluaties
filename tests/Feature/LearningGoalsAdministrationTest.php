<?php

namespace Tests\Feature;

use App\Models\CoreCompetency;
use App\Models\EducationDomain;
use App\Models\LearningGoal;
use App\Models\School;
use App\Models\User;
use App\Support\SchoolRoleCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class LearningGoalsAdministrationTest extends TestCase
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

    private function administrator(School $school): User
    {
        $user=User::factory()->create(['is_active'=>true,'is_platform_admin'=>false]);
        $user->schools()->attach($school->id,['role'=>'school_admin','is_active'=>true]);
        return $user;
    }

    public function test_both_admins_can_open_same_scoped_goal_library(): void
    {
        $school=$this->academy('GOAL-A');
        $other=$this->academy('GOAL-B');
        $admin=$this->administrator($school);
        $platform=User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);

        $this->assertSame(0,CoreCompetency::where('school_id',$school->id)->count());
        $this->assertSame(0,CoreCompetency::where('school_id',$other->id)->count());
        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id])
            ->get(route('school.education.goals'))
            ->assertOk()->assertSee('Kerncompetenties en leerdoelen')
            ->assertDontSee('Individuele gedrevenheid tonen')->assertDontSee('Leerdoelen importeren uit CSV');
        $this->actingAs($platform)
            ->get(route('platform.education.goals',['school_id'=>$school->id]))
            ->assertOk()->assertSee('Kerncompetenties en leerdoelen');
    }

    public function test_goals_support_common_or_restricted_applicability_and_stay_scoped(): void
    {
        $school=$this->academy('GOAL-C');
        $other=$this->academy('GOAL-D');
        $domain=EducationDomain::create(['school_id'=>$school->id,'name'=>'Muziek','code'=>'Mu','is_active'=>true]);
        $foreign=EducationDomain::create(['school_id'=>$other->id,'name'=>'Woord','code'=>'Wo','is_active'=>true]);
        $competency=CoreCompetency::create(['school_id'=>$school->id,'code'=>'3.0','name'=>'Vakdeskundigheid inzetten','sort_order'=>3,'is_active'=>true]);
        $foreignComp=CoreCompetency::create(['school_id'=>$other->id,'code'=>'3.0','name'=>'Eigen competentie','sort_order'=>3,'is_active'=>true]);
        $admin=$this->administrator($school);
        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id])
            ->post(route('school.education.goals.store'),[
                'core_competency_id'=>$competency->id,
                'description'=>'Je oefent met aandacht.',
            ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('learning_goals',[
            'school_id'=>$school->id,'description'=>'Je oefent met aandacht.',
            'education_domain_id'=>null,'grade_code'=>null,'evaluation_type'=>null,
        ]);
        $this->post(route('school.education.goals.store'),[
            'core_competency_id'=>$competency->id,
            'description'=>'Je ontwikkelt je instrumenttechniek.',
            'education_domain_id'=>$domain->id,'grade_code'=>'3','evaluation_type'=>'icj',
        ])->assertSessionHasNoErrors();
        $this->get(route('school.education.goals',['domain'=>$domain->id]))
            ->assertOk()->assertSee('Je ontwikkelt je instrumenttechniek.');
        $this->post(route('school.education.goals.store'),[
            'core_competency_id'=>$competency->id,
            'description'=>'Mag niet','education_domain_id'=>$foreign->id,
        ])->assertNotFound();
        $this->post(route('school.education.goals.store'),[
            'core_competency_id'=>$foreignComp->id,'description'=>'Mag niet',
        ])->assertNotFound();
        $goal=LearningGoal::where('school_id',$school->id)->where('description','Je ontwikkelt je instrumenttechniek.')->firstOrFail();
        $this->put(route('school.education.goals.update',['goal'=>$goal->id]),[
            'core_competency_id'=>$competency->id,'description'=>'Aangepast leerdoel',
            'is_active'=>'0',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('learning_goals',[
            'id'=>$goal->id,'description'=>'Aangepast leerdoel','is_active'=>false,
        ]);
        $this->assertSame(0,LearningGoal::where('school_id',$other->id)->count());
    }

    public function test_csv_import_is_replayable_and_rejects_foreign_domains_atomically(): void
    {
        $school=$this->academy('GOAL-CSV');
        $other=$this->academy('GOAL-CSV2');
        $admin=$this->administrator($school);
        EducationDomain::create(['school_id'=>$school->id,'name'=>'Muziek','code'=>'Mu','is_active'=>true]);
        EducationDomain::create(['school_id'=>$other->id,'name'=>'Woord','code'=>'Wo','is_active'=>true]);
        foreach (['1.0'=>'Individuele gedrevenheid tonen','3.0'=>'Vakdeskundigheid inzetten'] as $code=>$name) {
            CoreCompetency::create(['school_id'=>$school->id,'code'=>$code,'name'=>$name,'sort_order'=>(int)$code,'is_active'=>true]);
        }
        $csv="competency_code;competency_name;goal;domain;grade_code;evaluation_type;source\n"
            ."1.0;Individuele gedrevenheid tonen;Je toont betrokkenheid.;Muziek;2;ICJ;ICJ Muziek graad 2\n"
            ."3.0;Vakdeskundigheid inzetten;Je oefent regelmatig.;Muziek;2;ICJ;ICJ Muziek graad 2\n";
        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id]);
        for($i=0;$i<2;$i++){
            $this->post(route('school.education.goals.import'),[
                'file'=>UploadedFile::fake()->createWithContent('leerdoelen.csv',$csv),
            ])->assertSessionHasNoErrors();
        }
        $this->assertSame(2,LearningGoal::where('school_id',$school->id)->count());
        $invalid="competency_code;goal;domain;grade_code;evaluation_type\n"
            ."1.0;Nog een doel;Muziek;2;ICJ\n"
            ."3.0;Fout domein;Woord;2;ICJ\n";
        $this->post(route('school.education.goals.import'),[
            'file'=>UploadedFile::fake()->createWithContent('leerdoelen.csv',$invalid),
        ])->assertSessionHasErrors('file');
        $this->assertSame(2,LearningGoal::where('school_id',$school->id)->count());
    }

    public function test_pasted_goals_allow_blank_sort_order_and_skip_duplicates_in_both_admins(): void
    {
        $school=$this->academy('GOAL-PASTE');
        $other=$this->academy('GOAL-PASTE2');
        $domain=EducationDomain::create(['school_id'=>$school->id,'name'=>'Muziek','code'=>'Mu','is_active'=>true]);
        $foreign=EducationDomain::create(['school_id'=>$other->id,'name'=>'Woord','code'=>'Wo','is_active'=>true]);
        $competency=CoreCompetency::create(['school_id'=>$school->id,'code'=>'1.0','name'=>'Gedrevenheid','is_active'=>true]);
        $admin=$this->administrator($school);
        $platform=User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);
        $data=[
            'core_competency_id'=>$competency->id,
            'description'=>"Je oefent.\r\n\r\nJe luistert.\nJe oefent.",
            'education_domain_id'=>$domain->id,'grade_code'=>'2',
            'sort_order'=>'','source'=>'','evaluation_type'=>'',
        ];
        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id])
            ->post(route('school.education.goals.store'),$data)->assertSessionHasNoErrors();
        $this->assertSame(2,LearningGoal::where('school_id',$school->id)->count());
        $this->assertDatabaseHas('learning_goals',['school_id'=>$school->id,'description'=>'Je oefent.','sort_order'=>0,'grade_code'=>'2','education_domain_id'=>$domain->id]);
        $this->post(route('school.education.goals.store'),array_replace($data,['description'=>"Een geldig doel\n".str_repeat('a',3001)]))
            ->assertSessionHasErrors('description');
        $this->assertSame(2,LearningGoal::where('school_id',$school->id)->count());
        $this->post(route('school.education.goals.store'),array_replace($data,['education_domain_id'=>$foreign->id]))->assertNotFound();
        $this->actingAs($platform)->post(route('platform.education.goals.store',['school_id'=>$school->id]),$data)
            ->assertSessionHasNoErrors();
        $this->assertSame(2,LearningGoal::where('school_id',$school->id)->count());
        $this->post(route('platform.education.goals.store',['school_id'=>$school->id]),array_replace($data,['description'=>'Je presenteert.']))
            ->assertSessionHasNoErrors();
        $this->assertSame(3,LearningGoal::where('school_id',$school->id)->count());
        $this->assertSame(0,LearningGoal::where('school_id',$other->id)->count());
    }

    public function test_goal_library_groups_by_competency_and_filters_domain_and_grade_in_both_admins(): void
    {
        $school=$this->academy('GOAL-GROUP');
        $other=$this->academy('GOAL-GROUP2');
        $music=EducationDomain::create(['school_id'=>$school->id,'name'=>'Muziek','code'=>'Mu','is_active'=>true]);
        $word=EducationDomain::create(['school_id'=>$school->id,'name'=>'Woord','code'=>'Wo','is_active'=>true]);
        $competency=CoreCompetency::create(['school_id'=>$school->id,'code'=>'1.0','name'=>'Gedrevenheid','is_active'=>true]);
        $foreign=CoreCompetency::create(['school_id'=>$other->id,'code'=>'1.0','name'=>'Andere competentie','is_active'=>true]);
        foreach ([
            ['Je speelt muziek.', $music->id,'2'],
            ['Je speelt samen.', $music->id,'2'],
            ['Je speelt gevorderd.', $music->id,'3'],
            ['Je vertelt verhalen.', $word->id,'2'],
            ['Je toont inzet.', null,'2'],
        ] as [$description,$domain,$grade]) {
            LearningGoal::create(['school_id'=>$school->id,'core_competency_id'=>$competency->id,'description'=>$description,'education_domain_id'=>$domain,'grade_code'=>$grade]);
        }
        LearningGoal::create(['school_id'=>$other->id,'core_competency_id'=>$foreign->id,'description'=>'Verborgen doel']);
        $admin=$this->administrator($school);
        $platform=User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);
        $filters=['domain'=>$music->id,'grade'=>'2'];
        $this->actingAs($admin)->withSession(['active_school_id'=>$school->id])
            ->get(route('school.education.goals',$filters))
            ->assertOk()->assertSee('Leerdoelen per domein en graad')
            ->assertSee('Je speelt muziek.')->assertSee('Je speelt samen.')
            ->assertDontSee('Je speelt gevorderd.')->assertDontSee('Je vertelt verhalen.')
            ->assertDontSee('Je toont inzet.')->assertDontSee('Verborgen doel');
        $this->get(route('school.education.goals',['domain'=>'general','grade'=>'2']))
            ->assertOk()->assertSee('Je toont inzet.')->assertDontSee('Je speelt muziek.');
        $this->actingAs($platform)->get(route('platform.education.goals',$filters+['school_id'=>$school->id]))
            ->assertOk()->assertSee('Je speelt muziek.')->assertDontSee('Je vertelt verhalen.')->assertDontSee('Verborgen doel');
    }

    public function test_versioned_curriculum_preserves_many_to_many_references_and_tenant_scope(): void
    {
        $school=$this->academy('CURRICULUM-A');$other=$this->academy('CURRICULUM-B');
        $domain=EducationDomain::create(['school_id'=>$school->id,'name'=>'Muziek','code'=>'Mu','is_active'=>true]);
        $foreign=EducationDomain::create(['school_id'=>$other->id,'name'=>'Woord','code'=>'Wo','is_active'=>true]);
        $comp=CoreCompetency::create(['school_id'=>$school->id,'code'=>'1.0','name'=>'Gedrevenheid','is_active'=>true]);
        $admin=$this->administrator($school);$this->actingAs($admin)->withSession(['active_school_id'=>$school->id]);
        $prefix='school.education.goals.curriculum';
        $this->get(route($prefix))->assertRedirect(route('school.education.goals'));
        $data=['education_domain_id'=>$domain->id,'framework'=>'GO!','version_label'=>'2026'];
        $this->post(route($prefix.'.store'),array_replace($data,['education_domain_id'=>$foreign->id]))->assertNotFound();
        $this->post(route($prefix.'.store'),$data)->assertSessionHasNoErrors();
        $version=\Illuminate\Support\Facades\DB::table('curriculum_versions')->value('id');
        $this->post(route($prefix.'.tracks',['version'=>$version]),['grade_code'=>'4','name'=>'Creërend Muzikant','expected_objectives'=>2])->assertSessionHasNoErrors();
        $this->post(route($prefix.'.tracks',['version'=>$version]),['grade_code'=>'4','name'=>'Vertolkend Muzikant','expected_objectives'=>2])->assertSessionHasNoErrors();
        $tracks=\Illuminate\Support\Facades\DB::table('curriculum_tracks')->orderBy('id')->pluck('id');
        foreach($tracks as $track){
            $url=route($prefix.'.paste',['version'=>$version,'track'=>$track]);
            $payload=['core_competency_id'=>$comp->id,'kind'=>'objectives','text'=>"1 toont aandacht.\n2 toont nieuwsgierigheid."];
            $this->post($url,$payload)->assertSessionHasNoErrors();
            $this->post($url,$payload)->assertSessionHasNoErrors();
            $this->post($url,['core_competency_id'=>$comp->id,'kind'=>'sentences','text'=>"1. Je luistert en kijkt. (1, 2)\n2. Fout. (99)"])->assertSessionHasErrors('text');
            $this->assertSame(0,\Illuminate\Support\Facades\DB::table('curriculum_sentences')->where('curriculum_track_id',$track)->count());
            $this->post($url,['core_competency_id'=>$comp->id,'kind'=>'sentences','text'=>"1. Je luistert en kijkt. (1, 2)\n2. Je blijft nieuwsgierig. (2)"])->assertSessionHasNoErrors();
        }
        $this->assertDatabaseCount('curriculum_objectives',4);
        $this->assertDatabaseCount('curriculum_sentences',4);
        $this->assertDatabaseCount('curriculum_sentence_objectives',6);
        $this->get(route('school.education.goals',['domain'=>$domain->id,'grade'=>'4','version_id'=>$version,'track_name'=>'Creërend Muzikant']))->assertOk()->assertSee('Creërend Muzikant')->assertSee('Vertolkend Muzikant')->assertSee('Doelen: 1, 2');
        $this->post(route($prefix.'.year',['version'=>$version]),['school_year'=>'2026-2027','confirm'=>1])->assertSessionHasErrors('version');
        $this->post(route($prefix.'.publish',['version'=>$version]),['confirm'=>1])->assertSessionHasNoErrors();
        $this->post(route($prefix.'.paste',['version'=>$version,'track'=>$tracks[0]]),['core_competency_id'=>$comp->id,'kind'=>'objectives','text'=>'1 gewijzigd.'])->assertSessionHasErrors('version');
        $this->post(route($prefix.'.year',['version'=>$version]),['school_year'=>'2026-2027','confirm'=>1])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('curriculum_school_years',['school_id'=>$school->id,'school_year'=>'2026-2027','curriculum_version_id'=>$version]);
        $teacher=User::factory()->create(['is_active'=>true,'is_platform_admin'=>false]);
        $teacher->schools()->attach($school->id,['role'=>'teacher','is_active'=>true]);
        $this->actingAs($teacher)->post(route($prefix.'.store'),$data)->assertForbidden();
        $this->actingAs($this->administrator($other))->withSession(['active_school_id'=>$other->id])->get(route($prefix,['version_id'=>$version]))->assertNotFound();
        $platform=User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);
        $this->actingAs($platform)->get(route('platform.education.goals',['school_id'=>$school->id,'domain'=>$domain->id,'grade'=>'4','version_id'=>$version]))->assertOk()->assertSee('Gepubliceerd');
        $this->get(route('platform.education.goals.curriculum',['school_id'=>$other->id,'version_id'=>$version]))->assertNotFound();
    }

    public function test_inline_paste_creates_version_and_track_atomically_and_shows_links_on_goals_page(): void
    {
        $school=$this->academy('KA-VR');$other=$this->academy('INLINE-B');
        $domain=EducationDomain::create(['school_id'=>$school->id,'name'=>'Muziek','code'=>'Mu','is_active'=>true]);
        $foreign=EducationDomain::create(['school_id'=>$other->id,'name'=>'Woord','code'=>'Wo','is_active'=>true]);
        $comp=CoreCompetency::create(['school_id'=>$school->id,'code'=>'1.0','name'=>'Gedrevenheid','is_active'=>true]);
        $this->actingAs($this->administrator($school))->withSession(['active_school_id'=>$school->id]);
        $url=route('school.education.goals',['domain'=>$domain->id,'grade'=>'4']);
        $this->get($url)->assertOk()->assertSee('Creërend Muzikant')->assertSee('Vertolkend Muzikant')->assertSee('Officiële leerplandoelen')->assertSee('Evaluatiezinnen');
        $payload=['education_domain_id'=>$domain->id,'grade_code'=>'4','track_name'=>'Creërend Muzikant','core_competency_id'=>$comp->id,'objectives'=>"1 toont inzet.\n2 toont vertrouwen.",'sentences'=>"1. Je toont inzet en vertrouwen. (1, 2)\n2. Je gelooft in jezelf. (2)"];
        $post=route('school.education.goals.curriculum.inline');
        $this->post($post,array_replace($payload,['sentences'=>'1. Fout. (99)']))->assertSessionHasErrors('text');
        $this->assertDatabaseCount('curriculum_versions',0);
        $this->post($post,array_replace($payload,['education_domain_id'=>$foreign->id]))->assertNotFound();
        $this->post($post,$payload)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('curriculum_versions',1);
        $this->assertDatabaseCount('curriculum_tracks',1);
        $this->assertDatabaseCount('curriculum_sentence_objectives',3);
        $version=\Illuminate\Support\Facades\DB::table('curriculum_versions')->value('id');
        $this->get($url)->assertOk()->assertSee('Je toont inzet en vertrouwen.')->assertSee('Doelen: 1, 2')->assertSee('data-cu-ref',false);
        $this->post($post,$payload+['version_id'=>$version])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('curriculum_sentence_objectives',3);
        $this->post($post,array_replace($payload,['version_id'=>$version,'track_name'=>'Vertolkend Muzikant']))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('curriculum_tracks',2);
        $this->assertDatabaseCount('curriculum_sentence_objectives',6);
        $this->get(route('school.education.goals',['domain'=>$domain->id,'grade'=>'3']))->assertOk()->assertDontSee('Je toont inzet en vertrouwen.');
        $platform=User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);
        $this->actingAs($platform)->get(route('platform.education.goals',['school_id'=>$school->id,'domain'=>$domain->id,'grade'=>'4']))->assertOk()->assertSee('Doelen: 1, 2');
    }

    public function test_reset_legacy_goals_preserves_competencies_new_curriculum_and_other_academies(): void
    {
        $school=$this->academy('RESET-GOALS');$other=$this->academy('RESET-GOALS-B');
        $domain=EducationDomain::create(['school_id'=>$school->id,'name'=>'Muziek','code'=>'Mu','is_active'=>true]);
        $comp=CoreCompetency::create(['school_id'=>$school->id,'code'=>'1.0','name'=>'Gedrevenheid','is_active'=>true]);
        $foreign=CoreCompetency::create(['school_id'=>$other->id,'code'=>'1.0','name'=>'Andere','is_active'=>true]);
        $first=LearningGoal::create(['school_id'=>$school->id,'core_competency_id'=>$comp->id,'description'=>'Oud doel','is_active'=>true]);
        LearningGoal::create(['school_id'=>$school->id,'core_competency_id'=>$comp->id,'description'=>'Oud inactief doel','is_active'=>false]);
        $keep=LearningGoal::create(['school_id'=>$other->id,'core_competency_id'=>$foreign->id,'description'=>'Andere school']);
        $this->actingAs($this->administrator($school))->withSession(['active_school_id'=>$school->id]);
        $this->post(route('school.education.goals.curriculum.inline'),['education_domain_id'=>$domain->id,'grade_code'=>'2','track_name'=>'Algemeen','core_competency_id'=>$comp->id,'objectives'=>'1 toont inzet.','sentences'=>'1. Je toont inzet. (1)'])->assertSessionHasNoErrors();
        $page=route('school.education.goals');$reset=route('school.education.goals.reset-legacy');
        $preview=$this->get($page)->assertOk()->assertSee('Oude leerdoelen wissen')->viewData('legacyReset');
        $this->assertSame(2,$preview['count']);
        $this->post($reset,['reset_hash'=>$preview['hash']])->assertSessionHasErrors('confirm');
        $first->update(['description'=>'Gewijzigd oud doel']);
        $this->post($reset,['reset_hash'=>$preview['hash'],'confirm'=>1])->assertSessionHasErrors('reset');
        $this->assertDatabaseCount('learning_goals',3);
        $preview=$this->get($page)->assertOk()->viewData('legacyReset');
        $teacher=User::factory()->create(['is_active'=>true,'is_platform_admin'=>false]);
        $teacher->schools()->attach($school->id,['role'=>'teacher','is_active'=>true]);
        $this->actingAs($teacher)->post($reset,['reset_hash'=>$preview['hash'],'confirm'=>1])->assertForbidden();
        $platform=User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);
        $this->actingAs($platform)->post(route('platform.education.goals.reset-legacy',['school_id'=>$school->id]),['reset_hash'=>$preview['hash'],'confirm'=>1])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('learning_goals',1);
        $this->assertDatabaseHas('learning_goals',['id'=>$keep->id]);
        $this->assertDatabaseHas('core_competencies',['id'=>$comp->id]);
        $this->assertDatabaseCount('curriculum_objectives',1);
        $this->assertDatabaseCount('curriculum_sentences',1);
        $this->assertDatabaseCount('curriculum_sentence_objectives',1);
    }

    public function test_goal_library_navigation_is_under_student_tracking_in_both_admins(): void
    {
        $school=$this->academy('NAV-LVS');
        $this->actingAs($this->administrator($school))->withSession(['active_school_id'=>$school->id]);
        $schoolPage=$this->get(route('school.education.goals'))->assertOk();
        $platform=User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);
        $platformPage=$this->actingAs($platform)->get(route('platform.education.goals',['school_id'=>$school->id]))->assertOk();
        foreach([$schoolPage,$platformPage] as $page){
            $page->assertSee('Leerlingvolgsysteem')->assertSee('Leerdoelopvolging')->assertSee('Evaluatierapporten')->assertSee('Evaluatieperiodes');
            $html=$page->getContent();
            $this->assertMatchesRegularExpression('/<details\b[^>]*data-nav-section="evaluations"[^>]*\sopen(?:\s|=|>)/',$html);
            $this->assertMatchesRegularExpression('/data-nav-section="evaluations"[^>]*>.*?Instellingen.*?Kerncompetenties en leerdoelen.*?<\/details>/s',$html);
            $this->assertDoesNotMatchRegularExpression('/data-nav-section="education"[^>]*>(?:(?!<\/details>).)*Kerncompetenties en leerdoelen/s',$html);
            $page->assertDontSee('Individuele evaluaties (ICJ)')->assertDontSee('Klassikale evaluaties (KCJ)');
        }
    }
}
