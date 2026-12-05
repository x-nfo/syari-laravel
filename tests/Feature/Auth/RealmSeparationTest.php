<?php

use App\Enums\OrderState;
use App\Enums\UserRole;
use App\Filament\Auth\AdminLogin;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Services\RbacService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function realmOrder(Customer|User $buyer): Order
{
    return Order::query()->create([
        'code' => 'KRM-REALM-'.strtoupper(bin2hex(random_bytes(4))),
        'user_id' => $buyer->id,
        'customer_email' => $buyer->email,
        'customer_name' => $buyer->name,
        'state' => OrderState::Paid,
        'shipping_address' => [
            'full_name' => $buyer->name,
            'street_line1' => 'Jl. Realm No. 1',
            'city' => 'Jakarta',
            'country_code' => 'ID',
        ],
        'subtotal' => 100000,
        'shipping_total' => 0,
        'grand_total' => 100000,
        'placed_at' => now(),
    ]);
}

test('customer cannot authenticate through the admin panel login', function (): void {
    $this->seed(RbacSeeder::class);

    $customer = Customer::factory()->create();

    Livewire::test(AdminLogin::class)
        ->fillForm([
            'email' => $customer->email,
            'password' => 'password',
        ])
        ->call('authenticate')
        ->assertHasFormErrors(['email']);

    expect(auth()->guard('web')->check())->toBeFalse()
        ->and($customer->fresh()->canAccessPanel(filament()->getPanel('admin')))->toBeFalse();
});

test('staff cannot authenticate through the storefront login', function (): void {
    $this->seed(RbacSeeder::class);

    $staff = User::factory()->create(['role' => UserRole::Admin]);
    app(RbacService::class)->syncUserRoles($staff, ['super_admin']);

    $this->post(route('login.store'), [
        'email' => $staff->email,
        'password' => 'password',
    ]);

    $this->assertGuest('customer');
});

test('customer cannot open another customer order confirmation', function (): void {
    $this->seed(RbacSeeder::class);

    $owner = Customer::factory()->create();
    $intruder = Customer::factory()->create();
    $order = realmOrder($owner);

    $this->actingAs($intruder)
        ->get(route('storefront.checkout.confirmation', ['lang' => 'id', 'orderCode' => $order->code]))
        ->assertForbidden();

    $this->actingAs($owner)
        ->get(route('storefront.checkout.confirmation', ['lang' => 'id', 'orderCode' => $order->code]))
        ->assertOk();
});

test('staff session cannot open the storefront account area', function (): void {
    $this->seed(RbacSeeder::class);

    $staff = User::factory()->create(['role' => UserRole::Admin]);
    app(RbacService::class)->syncUserRoles($staff, ['super_admin']);

    auth()->guard('web')->setUser($staff);

    $this->get(route('storefront.account', ['lang' => 'id']))
        ->assertRedirect(route('login'));
});

test('staff manage their own profile inside the panel', function (): void {
    $this->seed(RbacSeeder::class);

    $staff = User::factory()->create(['role' => UserRole::Admin]);
    app(RbacService::class)->syncUserRoles($staff, ['super_admin']);

    $this->actingAs($staff)->get('/admin/profile')->assertOk();
    $this->actingAs($staff)->get('/admin/users')->assertOk();

    $customer = Customer::factory()->create();

    $this->actingAs($customer)->get('/admin/profile')->assertRedirect('/admin/login');
});

test('staff password reset screen is rendered in the panel realm', function (): void {
    $this->seed(RbacSeeder::class);

    $this->get('/admin/password-reset/request')->assertOk();
});
