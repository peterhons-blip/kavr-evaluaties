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
}
