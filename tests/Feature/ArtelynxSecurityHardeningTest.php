<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ArtelynxSecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_responses_have_browser_security_headers(): void
    {
        $admin=User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);
        $this->actingAs($admin)->get(route('platform.operations.performance'))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options','nosniff')
            ->assertHeader('X-Frame-Options','SAMEORIGIN')
            ->assertHeader('Referrer-Policy','no-referrer')
            ->assertHeader('Permissions-Policy','camera=(), microphone=(), geolocation=()')
            ->assertHeader('Cache-Control','no-store, private');
    }

    public function test_old_password_session_is_denied_after_password_change(): void
    {
        $admin=User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);
        $old=Auth::guard('web')->hashPasswordForCookie($admin->getAuthPassword());
        $admin->forceFill(['password'=>Hash::make('Another-test-password-2026')])->save();
        $this->actingAs($admin)->withSession(['password_hash_web'=>$old])
            ->get(route('platform.operations.performance'))->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
