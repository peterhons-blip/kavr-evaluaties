<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\User;
use App\Support\SchoolRoleCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class Dko3TeacherImportTest extends TestCase
{
    use RefreshDatabase;

    private function school(string $code): School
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

    public function test_full_dko3_import_is_school_scoped_and_hides_missing_teachers(): void
    {
        $a = $this->school('A');
        $b = $this->school('B');
        $admin = User::factory()->create(['is_platform_admin' => true, 'is_active' => true]);

        $gone = User::factory()->create([
            'first_name' => 'Oude',
            'last_name' => 'Leerkracht',
            'email' => 'gone@example.test',
            'is_active' => true,
        ]);
        $gone->schools()->attach($a->id,['role'=>'teacher','is_active'=>true]);
        $gone->schools()->attach($b->id,['role'=>'teacher','is_active'=>true]);

        $kept = User::factory()->create([
            'first_name'=>'Tess','last_name'=>'Oud',
            'email'=>'tess@example.test',
            'is_active'=>true,
        ]);
        $kept->schools()->attach($a->id,['role'=>'teacher','is_active'=>true]);

        $csv = "voornaam;familienaam;e-mailadres\nTess;Nieuw;tess@example.test\nNoor;Nieuwe;noor@example.test\n";
        $this->actingAs($admin)
            ->post(route('platform.users.import.preview'), [
                'school_id' => $a->id,
                'mode' => 'full',
                'file' => UploadedFile::fake()->createWithContent('personeel.csv', $csv),
            ])
            ->assertOk()
            ->assertSee('DKO3-import controleren')
            ->assertSee('gone@example.test');

        $token = session('dko3_import_token');
        $this->assertNotEmpty($token);

        $this->post(route('platform.users.import.commit'), [
            'token' => $token,
            'confirm' => '1',
        ])->assertRedirect(route('platform.users.index', ['school_id' => $a->id]));

        $this->assertDatabaseHas('users', ['email'=>'tess@example.test', 'last_name'=>'Nieuw']);
        $this->assertDatabaseHas('users', ['email'=>'noor@example.test']);
        $this->assertDatabaseHas('school_user',[
            'school_id'=>$a->id,'user_id'=>$gone->id,'is_active'=>false
        ]);
        $this->assertDatabaseHas('school_user',[
            'school_id'=>$b->id,'user_id'=>$gone->id,'is_active'=>true
        ]);
        $this->assertTrue($gone->fresh()->is_active);
        $this->assertNotNull(
            \Illuminate\Support\Facades\DB::table('school_user')
                ->where('school_id',$a->id)->where('user_id',$gone->id)
                ->value('dko3_hidden_at')
        );

        // Verdwenen uit DKO3 betekent schoolkoppeling inactief en historisch zichtbaar,
        // niet verwijderen of verbergen uit de beheeradministratie.
        $this->get(route('platform.users.index', ['school_id'=>$a->id, 'school_status'=>'inactive']))
            ->assertOk()->assertSee('gone@example.test')
            ->assertSee('Niet meer in DKO3 (gearchiveerd)')
            ->assertSee('Geen schooltoegang');
        $this->get(route('platform.users.index', ['school_id'=>$a->id, 'school_status'=>'inactive']), ['X-Requested-With'=>'XMLHttpRequest'])
            ->assertOk()->assertSee('Geen schooltoegang');
        $this->get(route('platform.users.index', ['school_id'=>$a->id, 'school_status'=>'active']))
            ->assertOk()->assertDontSee('gone@example.test');

        // Platformadmin heeft niet automatisch een actieve schoolkoppeling.
        // Maak die expliciet om het schoolgebonden overzicht te kunnen testen.
        $admin->schools()->attach($a->id, ['role' => 'school_admin', 'is_active' => true]);
        $this->actingAs($admin)->withSession(['active_school_id' => $a->id])
            ->get(route('school.members.index', ['status' => 'inactive']))
            ->assertOk()->assertSee('gone@example.test')
            ->assertSee('Niet meer in DKO3 (gearchiveerd)');
        $this->get(route('school.members.index', ['status' => 'active']))
            ->assertOk()->assertDontSee('gone@example.test');

        $this->actingAs($gone)->withSession(['active_school_id' => $a->id])
            ->get(route('dashboard'))->assertRedirect(route('schools.select'));
        $this->actingAs($admin);

        $this->get(route('platform.users.index',['school_id'=>$b->id]))
            ->assertOk()->assertSee('gone@example.test');
    }

    public function test_full_staff_sync_archives_missing_administration_and_other_staff_roles_but_preserves_manual_guest_access(): void
    {
        $school=$this->school('A');$other=$this->school('B');
        $admin=User::factory()->create(['is_platform_admin'=>true,'is_active'=>true]);
        $departures=[];
        foreach(['administration','teacher','coordinator','director','viewer'] as $role){
            $person=User::factory()->create(['first_name'=>'Test','last_name'=>$role,'email'=>$role.'@example.test','is_active'=>true,'is_platform_admin'=>false]);
            $person->schools()->attach($school->id,['role'=>$role,'is_active'=>true,'dko3_managed'=>$role==='viewer']);
            $departures[$role]=$person;
        }
        $departures['teacher']->schools()->attach($other->id,['role'=>'teacher','is_active'=>true]);
        $guest=User::factory()->create(['email'=>'guest@example.test','is_active'=>true,'is_platform_admin'=>false]);
        $guest->schools()->attach($school->id,['role'=>'jury','is_active'=>true]);
        $csv="voornaam;familienaam;e-mailadres\nNoor;Nieuwe;noor@example.test\n";
        $this->actingAs($admin)->post(route('platform.users.import.preview'),['school_id'=>$school->id,'mode'=>'update_only','file'=>UploadedFile::fake()->createWithContent('staff.csv',$csv)])
            ->assertOk()->assertViewHas('stats',fn($s)=>$s['deactivate']===0);
        $this->post(route('platform.users.import.commit'),['token'=>session('dko3_import_token'),'confirm'=>1])->assertRedirect(route('platform.users.index',['school_id'=>$school->id]));
        $this->assertDatabaseHas('school_user',['school_id'=>$school->id,'user_id'=>$departures['administration']->id,'is_active'=>true]);
        $this->post(route('platform.users.import.preview'),['school_id'=>$school->id,'mode'=>'full','file'=>UploadedFile::fake()->createWithContent('staff.csv',$csv)])
            ->assertOk()->assertSee('administration@example.test')->assertSee('Administratie')->assertDontSee('guest@example.test')
            ->assertViewHas('stats',fn($s)=>$s['deactivate']===5);
        $this->post(route('platform.users.import.commit'),['token'=>session('dko3_import_token'),'confirm'=>1])->assertRedirect(route('platform.users.index',['school_id'=>$school->id]));
        foreach($departures as $person){
            $this->assertDatabaseHas('school_user',['school_id'=>$school->id,'user_id'=>$person->id,'is_active'=>false]);
            $this->assertNotNull(\Illuminate\Support\Facades\DB::table('school_user')->where('school_id',$school->id)->where('user_id',$person->id)->value('dko3_hidden_at'));
            $this->assertTrue($person->fresh()->is_active);
        }
        $this->assertDatabaseHas('school_user',['school_id'=>$other->id,'user_id'=>$departures['teacher']->id,'is_active'=>true]);
        $this->assertDatabaseHas('school_user',['school_id'=>$school->id,'user_id'=>$guest->id,'is_active'=>true]);
        $this->get(route('platform.users.index'))->assertOk()->assertDontSee('administration@example.test')->assertSee('teacher@example.test');
        $this->get(route('platform.users.index',['school_id'=>$school->id]))->assertOk()->assertDontSee('administration@example.test');
        $this->get(route('platform.users.index',['school_status'=>'all','q'=>'administration@example.test']))->assertOk()->assertSee('administration@example.test')->assertSee('Niet meer in DKO3 (gearchiveerd)');
        $this->get(route('platform.users.index',['school_id'=>$school->id,'school_status'=>'inactive']))->assertOk()->assertSee('administration@example.test');
    }

    public function test_full_import_never_deactivates_or_hides_platform_administrators(): void
    {
        $school = $this->school('A');
        $otherSchool = $this->school('B');

        $importer = User::factory()->create([
            'email' => 'importer@example.test',
            'is_platform_admin' => true,
            'is_active' => true,
        ]);
        $otherPlatformAdmin = User::factory()->create([
            'email' => 'protected@example.test',
            'is_platform_admin' => true,
            'is_active' => true,
        ]);
        $ordinaryTeacher = User::factory()->create([
            'email' => 'missing-teacher@example.test',
            'is_platform_admin' => false,
            'is_active' => true,
        ]);

        foreach ([$importer, $otherPlatformAdmin, $ordinaryTeacher] as $user) {
            $user->schools()->attach($school->id, ['role' => 'teacher', 'is_active' => true]);
        }
        $otherPlatformAdmin->schools()->attach($otherSchool->id, [
            'role' => 'teacher', 'is_active' => true,
        ]);

        $csv = "voornaam;familienaam;e-mailadres\nLena;Nieuw;lena@example.test\n";
        $this->actingAs($importer)
            ->post(route('platform.users.import.preview'), [
                'school_id' => $school->id,
                'mode' => 'full',
                'file' => UploadedFile::fake()->createWithContent('dko3.csv', $csv),
            ])
            ->assertOk()
            ->assertSee('missing-teacher@example.test')
            ->assertDontSee('protected@example.test')
            ->assertDontSee('importer@example.test');

        $this->post(route('platform.users.import.commit'), [
            'token' => session('dko3_import_token'),
            'confirm' => '1',
        ])->assertRedirect(route('platform.users.index', ['school_id' => $school->id]));

        foreach ([$importer, $otherPlatformAdmin] as $user) {
            $this->assertDatabaseHas('school_user', [
                'school_id' => $school->id,
                'user_id' => $user->id,
                'is_active' => true,
                'dko3_hidden_at' => null,
            ]);
            $this->assertTrue($user->fresh()->is_active);
        }

        $this->assertDatabaseHas('school_user', [
            'school_id' => $school->id,
            'user_id' => $ordinaryTeacher->id,
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('school_user', [
            'school_id' => $otherSchool->id,
            'user_id' => $otherPlatformAdmin->id,
            'is_active' => true,
            'dko3_hidden_at' => null,
        ]);
    }

    public function test_invalid_upload_does_not_deactivate_any_accounts(): void
    {
        $school = $this->school('A');
        $admin = User::factory()->create(['is_platform_admin'=>true,'is_active'=>true]);
        $existing = User::factory()->create(['email'=>'existing@example.test']);
        $existing->schools()->attach($school->id,['role'=>'teacher','is_active'=>true]);

        $this->actingAs($admin)
            ->from(route('platform.users.import'))
            ->post(route('platform.users.import.preview'), [
                'school_id'=>$school->id,
                'mode'=>'full',
                'file'=>UploadedFile::fake()->createWithContent(
                    'teachers.csv', "voornaam;familienaam;e-mailadres\nNaam;Test;not-an-email\n"
                ),
            ])
            ->assertRedirect(route('platform.users.import'))
            ->assertSessionHasErrors('file');

        $this->assertDatabaseHas('school_user',[
            'school_id'=>$school->id,'user_id'=>$existing->id,'is_active'=>true
        ]);
    }

    public function test_partial_dko3_import_preserves_missing_teachers_and_imports_metadata(): void
    {
        $school = $this->school('A');
        $admin = User::factory()->create(['is_platform_admin' => true, 'is_active' => true]);
        $old = User::factory()->create(['email' => 'old@example.test']);
        $old->schools()->attach($school->id, ['role' => 'teacher', 'is_active' => true]);

        $csv = "naam;e-mailadres account;rol(len);actieve opdrachten;vakgroepen;vestigingsplaatsen;vakken (huidig schooljaar);telefoonnummers\n"
            ."Binon, Robin;robin@example.test;leerkracht;ja;Muziek;Voeren, Zichen;Orkestslagwerk (klassiek);0470000000\n";

        $this->actingAs($admin)
            ->post(route('platform.users.import.preview'), [
                'school_id' => $school->id,
                'mode' => 'update_only',
                'file' => UploadedFile::fake()->createWithContent('dko3.csv', $csv),
            ])
            ->assertOk()
            ->assertSee('Toevoegen en bijwerken')
            ->assertSee('Orkestslagwerk');

        $token = session('dko3_import_token');
        $this->post(route('platform.users.import.commit'), [
            'token' => $token,
            'confirm' => '1',
        ])->assertRedirect();

        $this->assertDatabaseHas('users', [
            'email' => 'robin@example.test',
            'first_name' => 'Robin',
            'last_name' => 'Binon',
            'phone' => '0470000000',
        ]);
        $this->assertDatabaseHas('school_user', [
            'school_id' => $school->id,
            'user_id' => $old->id,
            'is_active' => true,
        ]);
        $user = User::where('email', 'robin@example.test')->firstOrFail();
        $this->assertDatabaseHas('school_user', [
            'school_id' => $school->id,
            'user_id' => $user->id,
            'role' => 'teacher',
            'dko3_subjects' => 'Orkestslagwerk (klassiek)',
            'dko3_locations' => 'Voeren, Zichen',
        ]);
    }

    public function test_import_preserves_existing_higher_school_role(): void
    {
        $school = $this->school('A');
        $admin = User::factory()->create(['is_platform_admin' => true, 'is_active' => true]);
        $director = User::factory()->create(['email' => 'director@example.test']);
        $director->schools()->attach($school->id, ['role' => 'director', 'is_active' => true]);

        $this->actingAs($admin)->post(route('platform.users.import.preview'), [
            'school_id' => $school->id,
            'mode' => 'update_only',
            'file' => UploadedFile::fake()->createWithContent('dko3.csv',
                "naam;e-mailadres account;vakken (huidig schooljaar)\nBinon, Robin;director@example.test;Muziek\n"),
        ])->assertOk();

        $this->post(route('platform.users.import.commit'), [
            'token' => session('dko3_import_token'), 'confirm' => '1',
        ])->assertRedirect();

        $this->assertDatabaseHas('school_user', [
            'school_id' => $school->id,
            'user_id' => $director->id,
            'role' => 'director',
            'dko3_subjects' => 'Muziek',
        ]);
    }

    public function test_transactional_email_fallback_and_administrative_role(): void
    {
        $school = $this->school('A');
        $admin = User::factory()->create(['is_platform_admin' => true, 'is_active' => true]);

        $csv = "naam;e-mailadres account;e-mailadressen transactioneel (gescheiden door komma);rol(len)\n"
            ."Binon, Robin;;robin.something@example.test,robin.binon@example.test;administratie\n";

        $this->actingAs($admin)->post(route('platform.users.import.preview'), [
            'school_id' => $school->id,
            'mode' => 'update_only',
            'file' => UploadedFile::fake()->createWithContent('dko3.csv', $csv),
        ])->assertOk()->assertSee('robin.binon@example.test');

        $this->post(route('platform.users.import.commit'), [
            'token' => session('dko3_import_token'),
            'confirm' => '1',
        ])->assertRedirect();

        $user = User::where('email', 'robin.binon@example.test')->firstOrFail();
        $this->assertDatabaseHas('school_user', [
            'school_id' => $school->id,
            'user_id' => $user->id,
            'role' => 'administration',
        ]);
    }

    public function test_ambiguous_transactional_addresses_are_rejected(): void
    {
        $school = $this->school('A');
        $admin = User::factory()->create(['is_platform_admin' => true, 'is_active' => true]);
        $csv = "naam;e-mailadres account;e-mailadressen transactioneel (gescheiden door puntkomma)\n"
            ."Binon, Robin;;robin.binon@school.example;binon.robin@other.example\n";
        // Een puntkomma moet binnen dit CSV-veld gequote worden.
        $csv = "naam;e-mailadres account;e-mailadressen transactioneel (gescheiden door puntkomma)\n"
            ."Binon, Robin;;\"robin.binon@school.example;binon.robin@other.example\"\n";

        $this->actingAs($admin)->from(route('platform.users.import'))->post(
            route('platform.users.import.preview'),
            [
                'school_id' => $school->id,
                'mode' => 'update_only',
                'file' => UploadedFile::fake()->createWithContent('dko3.csv', $csv),
            ]
        )->assertSessionHasErrors('file');
    }

    public function test_transactional_email_prefers_school_domain_then_gmail(): void
    {
        $school = $this->school('KA-VR');
        $admin = User::factory()->create(['is_platform_admin' => true, 'is_active' => true]);
        $csv = "naam;e-mailadres account;e-mailadressen transactioneel\n"
            ."Simenon, Colette;colette.simenon@gmail.com;\"random@elsewhere.test,colette.simenon@gmail.com,colette.simenon@ka-vr.be\"\n"
            ."Test, Lotte;;\"lotte.test@gmail.com,random@elsewhere.test\"\n";

        $this->actingAs($admin)->post(route('platform.users.import.preview'), [
            'school_id' => $school->id,
            'mode' => 'update_only',
            'file' => UploadedFile::fake()->createWithContent('dko3.csv', $csv),
        ])->assertOk()->assertSee('colette.simenon@ka-vr.be')
          ->assertSee('lotte.test@gmail.com');

        $this->post(route('platform.users.import.commit'), [
            'token' => session('dko3_import_token'),
            'confirm' => '1','email_choices'=>[1=>'lotte.test@gmail.com'],'reviewed'=>[1=>'1'],
        ])->assertRedirect(route('platform.users.index',['school_id'=>$school->id]));

        $this->assertDatabaseHas('users', [
            'first_name' => 'Colette',
            'last_name' => 'Simenon',
            'email' => 'colette.simenon@ka-vr.be',
        ]);
        $this->assertDatabaseHas('users', [
            'first_name' => 'Lotte',
            'last_name' => 'Test',
            'email' => 'lotte.test@gmail.com',
        ]);
    }

    public function test_ambiguous_school_addresses_require_explicit_choice(): void
    {
        $school=$this->school('KA-VR');$admin=User::factory()->create(['is_platform_admin'=>true,'is_active'=>true]);
        $csv="naam;e-mailadres account;e-mailadressen transactioneel\nVoorbeeld, Noor;;\"noor1@ka-vr.be,noor2@ka-vr.be\"\n";
        $this->actingAs($admin)->post(route('platform.users.import.preview'),['school_id'=>$school->id,'mode'=>'update_only','file'=>UploadedFile::fake()->createWithContent('dko3.csv',$csv)])
            ->assertOk()->assertSee('Meerdere schooladressen');
        $token=session('dko3_import_token');
        $this->post(route('platform.users.import.commit'),['token'=>$token,'confirm'=>1])->assertSessionHasErrors('file');
        $this->post(route('platform.users.import.commit'),['token'=>$token,'confirm'=>1,'email_choices'=>[0=>'noor2@ka-vr.be'],'reviewed'=>[0=>1]])
            ->assertRedirect(route('platform.users.index',['school_id'=>$school->id]));
        $this->assertDatabaseHas('users',['email'=>'noor2@ka-vr.be']);
    }

    public function test_kavr_import_corrects_existing_account_and_requires_review_for_proposed_mailbox(): void
    {
        $school=$this->school('KA-VR');$admin=User::factory()->create(['is_platform_admin'=>true,'is_active'=>true]);
        $existing=User::factory()->create(['first_name'=>'Noor','last_name'=>'Voorbeeld','email'=>'noor@example.test','is_active'=>true]);
        $existing->schools()->attach($school->id,['role'=>'teacher','is_active'=>true]);
        $password=$existing->getRawOriginal('password');
        $csv="naam;e-mailadres account;e-mailadressen transactioneel (gescheiden door komma);e-mailadressen transactioneel (gescheiden door puntkomma);e-mailadressen marketing (gescheiden door komma);stamboeknummer\n"
            ."Voorbeeld, Noor;noor@example.test;noor@example.test;;noor.voorbeeld@ka-vr.be;000123\n"
            ."Test, Alex;alex@example.test;;;;000124\n";
        $this->actingAs($admin)->post(route('platform.users.import.preview'),['school_id'=>$school->id,'mode'=>'full','file'=>UploadedFile::fake()->createWithContent('dko3.csv',$csv)])
            ->assertOk()->assertSee('noor.voorbeeld@ka-vr.be')->assertSee('alex.test@ka-vr.be')->assertSee('Geen schooladres in DKO3')->assertViewHas('stats',fn($s)=>$s['deactivate']===0&&$s['existing']===1);
        $token=session('dko3_import_token');
        $this->post(route('platform.users.import.commit'),['token'=>$token,'confirm'=>1])->assertSessionHasErrors('file');
        $this->assertSame('noor@example.test',$existing->fresh()->email);
        $this->post(route('platform.users.import.commit'),['token'=>$token,'confirm'=>1,'email_choices'=>[0=>'noor.voorbeeld@ka-vr.be',1=>'alex.test@ka-vr.be'],'reviewed'=>[0=>1,1=>1]])
            ->assertRedirect(route('platform.users.index',['school_id'=>$school->id]));
        $this->assertSame('noor.voorbeeld@ka-vr.be',$existing->fresh()->email);
        $this->assertSame($password,$existing->fresh()->getRawOriginal('password'));
        $this->assertDatabaseHas('school_user',['school_id'=>$school->id,'user_id'=>$existing->id,'dko3_staff_number'=>'000123','is_active'=>true]);
        $this->assertDatabaseHas('users',['email'=>'alex.test@ka-vr.be']);
        // Re-import with a changed source email recognizes the same stable staff identifier.
        $this->post(route('platform.users.import.preview'),['school_id'=>$school->id,'mode'=>'update_only','file'=>UploadedFile::fake()->createWithContent('dko3.csv',"naam;e-mailadres account;stamboeknummer\nVoorbeeld, Noor;noor.nieuw@ka-vr.be;000123\n")])
            ->assertOk()->assertViewHas('stats',fn($s)=>$s['existing']===1&&$s['new']===0);
        $this->post(route('platform.users.import.commit'),['token'=>session('dko3_import_token'),'confirm'=>1,'reviewed'=>[0=>1]])
            ->assertRedirect(route('platform.users.index',['school_id'=>$school->id]));
        $this->assertSame('noor.nieuw@ka-vr.be',$existing->fresh()->email);
    }

    public function test_preferred_domain_does_not_change_shared_global_account_or_create_duplicate(): void
    {
        $school=$this->school('KA-VR');$other=$this->school('OTHER');$admin=User::factory()->create(['is_platform_admin'=>true,'is_active'=>true]);
        $existing=User::factory()->create(['first_name'=>'Noor','last_name'=>'Voorbeeld','email'=>'noor@example.test']);
        foreach([$school,$other] as $s)$existing->schools()->attach($s->id,['role'=>'teacher','is_active'=>true]);
        $this->actingAs($admin)->from(route('platform.users.import'))->post(route('platform.users.import.preview'),['school_id'=>$school->id,'mode'=>'full','file'=>UploadedFile::fake()->createWithContent('dko3.csv',"naam;e-mailadres account;e-mailadressen transactioneel\nVoorbeeld, Noor;noor@example.test;noor.voorbeeld@ka-vr.be\n")])
            ->assertSessionHasErrors('file');
        $this->assertSame('noor@example.test',$existing->fresh()->email);
        $this->assertDatabaseMissing('users',['email'=>'noor.voorbeeld@ka-vr.be']);
    }

    public function test_staff_archive_is_school_scoped_reversible_and_preserves_identity(): void
    {
        $a=$this->school('KA-VR');$b=$this->school('OTHER');
        $admin=User::factory()->create(['is_platform_admin'=>false,'is_active'=>true]);
        $person=User::factory()->create(['first_name'=>'Noor','last_name'=>'Voorbeeld','email'=>'noor.voorbeeld@ka-vr.be','is_active'=>true]);
        $admin->schools()->attach($a->id,['role'=>'school_admin','is_active'=>true]);
        foreach([$a,$b] as $school)$person->schools()->attach($school->id,['role'=>'teacher','is_active'=>true]);
        $this->actingAs($admin)->withSession(['active_school_id'=>$a->id]);
        $this->get(route('school.members.index'))->assertOk()->assertSee('Verwijderen');
        $url=route('school.members.archive',$person);
        $this->post($url)->assertSessionHasErrors('confirm');
        $this->post($url,['confirm'=>1])->assertRedirect(route('school.members.index'));
        $this->assertDatabaseHas('school_user',['school_id'=>$a->id,'user_id'=>$person->id,'is_active'=>false]);
        $this->assertNotNull(\Illuminate\Support\Facades\DB::table('school_user')->where('school_id',$a->id)->where('user_id',$person->id)->value('staff_manually_archived_at'));
        $this->assertDatabaseHas('school_user',['school_id'=>$b->id,'user_id'=>$person->id,'is_active'=>true,'dko3_hidden_at'=>null]);
        $this->assertTrue($person->fresh()->is_active);
        $this->get(route('school.members.index'))->assertOk()->assertDontSee('noor.voorbeeld@ka-vr.be');
        $this->get(route('school.members.index',['status'=>'inactive']))->assertOk()->assertSee('Manueel verwijderd (gearchiveerd)')->assertSee('Herstellen');
        $this->post(route('school.members.restore',$person),['confirm'=>1])->assertRedirect();
        $this->assertDatabaseHas('school_user',['school_id'=>$a->id,'user_id'=>$person->id,'is_active'=>true,'dko3_hidden_at'=>null,'staff_manually_archived_at'=>null]);
        $this->post(route('school.members.archive',$admin),['confirm'=>1])->assertSessionHasErrors('user');
        $outsider=User::factory()->create(['is_active'=>true]);
        $b->users()->attach($outsider->id,['role'=>'teacher','is_active'=>true]);
        $this->post(route('school.members.archive',$outsider),['confirm'=>1])->assertNotFound();
        $platform=User::factory()->create(['is_platform_admin'=>true,'is_active'=>true]);
        $this->actingAs($platform)->post(route('platform.users.archive',['user'=>$person->id,'school_id'=>$a->id]),['confirm'=>1])->assertRedirect(route('platform.users.index',['school_id'=>$a->id]));
        $this->get(route('platform.users.index',['school_id'=>$a->id]))->assertOk()->assertDontSee('noor.voorbeeld@ka-vr.be');
        $this->get(route('platform.users.index',['school_id'=>$a->id,'school_status'=>'inactive']))->assertOk()->assertSee('Manueel verwijderd (gearchiveerd)');
        $this->post(route('platform.users.import.preview'),['school_id'=>$a->id,'mode'=>'update_only','file'=>UploadedFile::fake()->createWithContent('dko3.csv',"naam;account e-mail;e-mailadressen transactioneel\nVoorbeeld, Noor;noor.voorbeeld@ka-vr.be;\n")])->assertOk();
        $this->post(route('platform.users.import.commit'),['token'=>session('dko3_import_token'),'confirm'=>1])->assertRedirect(route('platform.users.index',['school_id'=>$a->id]));
        $this->assertDatabaseHas('school_user',['school_id'=>$a->id,'user_id'=>$person->id,'is_active'=>true,'staff_manually_archived_at'=>null,'dko3_hidden_at'=>null]);
    }

    public function test_platform_dashboard_counts_distinct_users_with_active_environment_access(): void
    {
        $school=$this->school('COUNT-A');$other=$this->school('COUNT-B');$inactive=$this->school('COUNT-C');
        $inactive->update(['is_active'=>false]);
        $admin=User::factory()->create(['is_platform_admin'=>true,'is_active'=>true]);
        $active=User::factory()->create(['is_platform_admin'=>false,'is_active'=>true,'email'=>'count-active@example.test','must_change_password'=>true]);
        foreach([$school,$other] as $s)$active->schools()->attach($s->id,['role'=>'teacher','is_active'=>true]);
        $archived=User::factory()->create(['is_platform_admin'=>false,'is_active'=>true,'email'=>'count-archived@example.test']);
        $archived->schools()->attach($school->id,['role'=>'teacher','is_active'=>false,'dko3_hidden_at'=>now()]);
        $disabled=User::factory()->create(['is_platform_admin'=>false,'is_active'=>true,'email'=>'count-disabled@example.test']);
        $disabled->schools()->attach($school->id,['role'=>'teacher','is_active'=>false]);
        $closed=User::factory()->create(['is_platform_admin'=>false,'is_active'=>true,'email'=>'count-closed@example.test']);
        $closed->schools()->attach($inactive->id,['role'=>'teacher','is_active'=>true]);
        $globalOff=User::factory()->create(['is_platform_admin'=>false,'is_active'=>false,'email'=>'count-global-off@example.test']);
        $globalOff->schools()->attach($school->id,['role'=>'teacher','is_active'=>true]);
        $standalone=User::factory()->create(['is_platform_admin'=>false,'is_active'=>true,'email'=>'count-standalone@example.test']);
        $response=$this->actingAs($admin)->get(route('platform.dashboard'))->assertOk()->assertSee('Gebruikers met actieve toegang');
        $this->assertSame(7,$response->viewData('stats')['users_total']);
        $this->assertSame(2,$response->viewData('stats')['users_active']);
        $list=$this->get(route('platform.users.index',['access'=>'active']))->assertOk()->assertSee($active->email);
        $this->assertSame(2,$list->viewData('users')->total());
        foreach([$archived,$disabled,$closed,$globalOff,$standalone] as $person)$list->assertDontSee($person->email);
        $this->assertSame(2,$this->get(route('platform.users.index',['access'=>'active']),['X-Requested-With'=>'XMLHttpRequest'])->assertOk()->viewData('users')->total());
    }

    public function test_bulk_deactivation_will_not_disable_the_current_administrator(): void
    {
        $admin = User::factory()->create(['is_platform_admin'=>true,'is_active'=>true]);
        $this->actingAs($admin)
            ->post(route('platform.users.bulk'), [
                'action'=>'deactivate',
                'user_ids'=>[$admin->id],
            ])
            ->assertSessionHasErrors('user_ids');

        $this->assertTrue($admin->fresh()->is_active);
    }
}
