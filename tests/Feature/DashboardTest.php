<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_customers_are_redirected_from_dashboard_to_account()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('storefront.account', ['lang' => 'id'], absolute: false));
    }

    public function test_authenticated_admins_are_redirected_from_dashboard_to_admin_panel()
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->actingAs($admin, 'web');

        $this->get(route('dashboard'))
            ->assertRedirect('/admin');

        $this->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) (app(HandleInertiaRequests::class)->version(request()) ?? ''),
        ])
            ->get(route('dashboard'))
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', url('/admin'));
    }
}
