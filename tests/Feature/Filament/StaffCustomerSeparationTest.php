<?php

use App\Enums\SystemRole;
use App\Enums\UserRole;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Customers\Pages\EditCustomer;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Filament\Resources\Customers\RelationManagers\AddressesRelationManager;
use App\Filament\Resources\Customers\RelationManagers\OrdersRelationManager;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\UserResource;
use App\Models\Address;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Services\RbacService;
use Database\Seeders\RbacSeeder;
use Livewire\Livewire;

function makeStaffUser(string $role = SystemRole::OrderFulfillment->value): User
{
    $staff = User::factory()->create(['role' => UserRole::Admin]);
    app(RbacService::class)->syncUserRoles($staff, [$role]);

    return $staff->refresh();
}

test('staff and customer menus are scoped to their own account type', function (): void {
    $this->seed(RbacSeeder::class);

    $superAdmin = User::factory()->create(['role' => UserRole::Admin]);
    app(RbacService::class)->syncUserRoles($superAdmin, [SystemRole::SuperAdmin->value]);

    $staff = makeStaffUser();
    $customer = User::factory()->create(['role' => UserRole::Customer]);

    $this->actingAs($superAdmin);

    Livewire::test(ListUsers::class)
        ->assertCanSeeTableRecords([$staff])
        ->assertCanNotSeeTableRecords([$customer]);

    Livewire::test(ListCustomers::class)
        ->assertCanSeeTableRecords([$customer])
        ->assertCanNotSeeTableRecords([$staff]);
});

test('customer resource uses its own route and cannot open staff records', function (): void {
    $this->seed(RbacSeeder::class);

    $superAdmin = User::factory()->create(['role' => UserRole::Admin]);
    app(RbacService::class)->syncUserRoles($superAdmin, [SystemRole::SuperAdmin->value]);

    $staff = makeStaffUser();
    $customer = User::factory()->create(['role' => UserRole::Customer]);

    $this->actingAs($superAdmin);

    $this->get('/admin/customers')->assertOk();
    $this->get('/admin/customers/'.$customer->id.'/edit')->assertOk();
    $this->get('/admin/customers/'.$staff->id.'/edit')->assertNotFound();

    $this->get('/admin/users')->assertOk();
    $this->get('/admin/users/'.$staff->id.'/edit')->assertOk();
    $this->get('/admin/users/'.$customer->id.'/edit')->assertNotFound();
});

test('customer support can view buyers but cannot edit them without update permission', function (): void {
    $this->seed(RbacSeeder::class);

    $customerSupport = User::factory()->create(['role' => UserRole::Customer]);
    app(RbacService::class)->syncUserRoles($customerSupport, [SystemRole::CustomerSupport->value]);

    $customer = User::factory()->create(['role' => UserRole::Customer]);

    $this->actingAs($customerSupport);

    $this->get('/admin/customers')->assertOk();
    $this->get('/admin/customers/'.$customer->id.'/edit')->assertForbidden();
    $this->get('/admin/users')->assertForbidden();
});

test('staff creation requires a panel role so the account does not fall into the customer list', function (): void {
    $this->seed(RbacSeeder::class);

    $superAdmin = User::factory()->create(['role' => UserRole::Admin]);
    app(RbacService::class)->syncUserRoles($superAdmin, [SystemRole::SuperAdmin->value]);

    $this->actingAs($superAdmin);

    Livewire::test(CreateUser::class)
        ->fillForm([
            'name' => 'Tanpa Role',
            'email' => 'tanpa.role@example.com',
            'locale' => 'id',
            'password' => 'StrongPass123!',
        ])
        ->call('create')
        ->assertHasFormErrors(['rbac_roles']);

    expect(User::query()->where('email', 'tanpa.role@example.com')->exists())->toBeFalse();
});

test('buyers are promoted from the customer page and staff are demoted from the staff page', function (): void {
    $this->seed(RbacSeeder::class);

    $superAdmin = User::factory()->create(['role' => UserRole::Admin]);
    app(RbacService::class)->syncUserRoles($superAdmin, [SystemRole::SuperAdmin->value]);

    $buyer = User::factory()->create(['role' => UserRole::Customer]);

    $this->actingAs($superAdmin);

    Livewire::test(EditCustomer::class, ['record' => $buyer->getRouteKey()])
        ->fillForm(['rbac_roles' => [SystemRole::OrderFulfillment->value]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($buyer->refresh()->role)->toBe(UserRole::Admin)
        ->and($buyer->hasRole(SystemRole::OrderFulfillment->value))->toBeTrue();

    Livewire::test(EditUser::class, ['record' => $buyer->getRouteKey()])
        ->fillForm(['rbac_roles' => []])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($buyer->refresh()->role)->toBe(UserRole::Customer);
});

test('resources expose distinct navigation labels and groups', function (): void {
    expect(UserResource::getNavigationLabel())->toBe('Staf & Hak Akses')
        ->and(UserResource::getNavigationGroup())->toBe('Akses & Keamanan')
        ->and(CustomerResource::getNavigationLabel())->toBe('Pelanggan')
        ->and(CustomerResource::getNavigationGroup())->toBe('Pelanggan & Interaksi');
});

test('customer support can view customer addresses and orders via view page', function (): void {
    $this->seed(RbacSeeder::class);

    $customerSupport = User::factory()->create(['role' => UserRole::Admin]);
    app(RbacService::class)->syncUserRoles($customerSupport, [SystemRole::CustomerSupport->value]);

    $buyer = User::factory()->create(['role' => UserRole::Customer]);

    $address = Address::query()->create([
        'user_id' => $buyer->id,
        'full_name' => 'Siti Aminah',
        'phone' => '081234567890',
        'street_line1' => 'Jl. Merdeka No. 10',
        'city' => 'Bandung',
        'province' => 'Jawa Barat',
        'postal_code' => '40115',
        'country_code' => 'ID',
        'is_default_shipping' => true,
        'is_default_billing' => false,
    ]);

    $order = Order::query()->create([
        'code' => 'KRM-TEST-001',
        'user_id' => $buyer->id,
        'customer_email' => $buyer->email,
        'customer_name' => $buyer->name,
        'shipping_address' => ['streetLine1' => 'Jl. Merdeka No. 10', 'city' => 'Bandung'],
        'subtotal' => 150000,
        'grand_total' => 150000,
        'placed_at' => now(),
    ]);

    $customer = Customer::query()->findOrFail($buyer->id);

    $this->actingAs($customerSupport);

    $this->get('/admin/customers/'.$customer->id)->assertOk();

    Livewire::test(AddressesRelationManager::class, [
        'ownerRecord' => $customer,
        'pageClass' => ViewCustomer::class,
    ])->assertCanSeeTableRecords([$address]);

    Livewire::test(OrdersRelationManager::class, [
        'ownerRecord' => $customer,
        'pageClass' => ViewCustomer::class,
    ])->assertCanSeeTableRecords([$order]);
});
