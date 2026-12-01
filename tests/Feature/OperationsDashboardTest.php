<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OperationsDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_operations_are_only_available_to_active_platform_admins(): void
    {
        $regular=User::factory()->create(['is_active'=>true,'is_platform_admin'=>false]);
        $admin=User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);
        foreach (['platform.operations.performance','platform.operations.security','platform.operations.tasks','platform.operations.backups'] as $name) {
            $this->get(route($name))->assertRedirect(route('login'));
            $this->actingAs($regular)->get(route($name))->assertForbidden();
            $this->actingAs($admin)->get(route($name))->assertOk()->assertHeader('Cache-Control','no-store, private');
            auth()->logout();
        }
    }

    public function test_security_page_does_not_expose_application_key(): void
    {
        $admin=User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);
        $this->actingAs($admin)->get(route('platform.operations.security'))
            ->assertOk()->assertSee('Applicatiesleutel aanwezig')
            ->assertDontSee('Handmatig te verifiëren')
            ->assertDontSee(config('app.key'));
    }

    public function test_missing_status_is_not_reported_as_success(): void
    {
        config(['artelynx_operations.status_directory'=>storage_path('nonexistent-operations-test')]);
        $admin=User::factory()->create(['is_active'=>true,'is_platform_admin'=>true]);
        $this->actingAs($admin)->get(route('platform.operations.backups'))
            ->assertOk()->assertSee('Nog geen status ontvangen');
    }
}
