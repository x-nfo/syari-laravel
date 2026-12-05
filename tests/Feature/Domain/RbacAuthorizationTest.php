<?php

use App\Enums\OrderState;
use App\Enums\PermissionName;
use App\Enums\ReviewState;
use App\Enums\SystemRole;
use App\Enums\UserRole;
use App\Filament\Pages\RajaOngkirShipping;
use App\Filament\Pages\SiteSettingsPage;
use App\Filament\Resources\Customers\Pages\EditCustomer;
use App\Filament\Resources\Inventory\Pages\ListInventory;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\ProductReviews\Pages\ListProductReviews;
use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Roles\Schemas\RoleForm;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Widgets\KarimaStatsOverview;
use App\Models\Order;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\SiteSetting;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\RbacService;
use Database\Seeders\RbacSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

function makeOrderForRbac(OrderState $state = OrderState::PaymentSubmitted): Order
{
    return Order::query()->create([
        'code' => 'KRM-RBAC'.strtoupper(bin2hex(random_bytes(3))).'2611281000',
        'customer_email' => 'buyer@example.com',
        'customer_name' => 'Aisyah',
        'customer_phone' => '08123456789',
        'state' => $state,
        'shipping_address' => ['street_line1' => 'Jl. Kemang', 'city' => 'Jakarta'],
        'subtotal' => 250000,
        'discount_total' => 0,
        'shipping_total' => 20000,
        'grand_total' => 270000,
        'payment_method' => 'bank_transfer',
        'payment_receipt_path' => $state === OrderState::PaymentSubmitted ? 'receipts/proof.jpg' : null,
        'placed_at' => now(),
        'locale' => 'id',
    ]);
}

test('rbac seeder and sync command idempotently seed all permissions, system roles, and promote legacy admins', function (): void {
    $legacyAdmin = User::factory()->create(['role' => UserRole::Admin, 'email' => 'owner@karimasyari.com']);
    $customer = User::factory()->create(['role' => UserRole::Customer, 'email' => 'customer@karimasyari.com']);

    $this->artisan('karima:rbac-sync', ['--promote-admins' => true])
        ->assertSuccessful();

    expect(Permission::query()->count())->toBe(count(PermissionName::cases()))
        ->and(Role::query()->count())->toBe(count(SystemRole::cases()))
        ->and($legacyAdmin->refresh()->hasRole(SystemRole::SuperAdmin->value))->toBeTrue()
        ->and($customer->refresh()->roles()->count())->toBe(0);

    // Running seeder + command again stays completely idempotent
    $this->seed(RbacSeeder::class);
    $this->artisan('karima:rbac-sync')->assertSuccessful();

    expect(Permission::query()->count())->toBe(count(PermissionName::cases()))
        ->and(Role::query()->count())->toBe(count(SystemRole::cases()));
});

test('finance role enforces least-privilege access across resources, actions, widgets, and pages', function (): void {
    $this->seed(RbacSeeder::class);

    $finance = User::factory()->create(['role' => UserRole::Customer]);
    app(RbacService::class)->syncUserRoles($finance, [SystemRole::Finance->value]);

    $paymentSubmittedOrder = makeOrderForRbac(OrderState::PaymentSubmitted);
    $paidOrder = makeOrderForRbac(OrderState::Paid);

    $this->actingAs($finance);

    // Allowed routes & permissions
    $this->get('/admin')->assertOk();
    $this->get('/admin/orders')->assertOk();
    $this->get('/admin/promotions')->assertOk();

    // Forbidden routes
    $this->get('/admin/products')->assertForbidden();
    $this->get('/admin/articles')->assertForbidden();
    $this->get('/admin/site-settings')->assertForbidden();
    $this->get('/admin/raja-ongkir-shipping')->assertForbidden();
    $this->get('/admin/roles')->assertForbidden();
    $this->get('/admin/users')->assertForbidden();

    // Horizon gate denied for finance
    expect(Gate::forUser($finance)->allows('viewHorizon'))->toBeFalse();

    // Dashboard widget shows Revenue stat for finance
    expect(KarimaStatsOverview::canView())->toBeTrue();
    Livewire::test(KarimaStatsOverview::class)
        ->assertSee('Total Omzet Terverifikasi')
        ->assertSee('Perlu Verifikasi Transfer');

    // Finance can see verifyPayment & exportCsv, but NOT startProcessing/markShipped
    Livewire::test(ListOrders::class)
        ->assertActionVisible('exportCsv')
        ->assertTableActionVisible('verifyPayment', $paymentSubmittedOrder)
        ->assertTableActionHidden('startProcessing', $paidOrder);

    // Finance can execute verifyPayment
    Livewire::test(ListOrders::class)
        ->callTableAction('verifyPayment', $paymentSubmittedOrder);

    expect($paymentSubmittedOrder->refresh()->state)->toBe(OrderState::Paid);
});

test('order fulfillment role can process and ship orders, view shipping simulator read-only, and cannot see revenue or verify payments', function (): void {
    $this->seed(RbacSeeder::class);

    $ops = User::factory()->create(['role' => UserRole::Customer]);
    app(RbacService::class)->syncUserRoles($ops, [SystemRole::OrderFulfillment->value]);

    $paymentSubmittedOrder = makeOrderForRbac(OrderState::PaymentSubmitted);
    $paidOrder = makeOrderForRbac(OrderState::Paid);

    $product = Product::query()->create(['slug' => 'abaya-ops', 'name' => ['id' => 'Abaya Ops', 'en' => 'Ops Abaya']]);
    $variant = ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'OPS-001',
        'name' => ['id' => 'Abaya Ops - M', 'en' => 'Ops Abaya - M'],
        'price' => 350000,
        'stock_on_hand' => 8,
        'track_inventory' => true,
    ]);

    $this->actingAs($ops);

    // Allowed pages
    $this->get('/admin')->assertOk();
    $this->get('/admin/orders')->assertOk();
    $this->get('/admin/orders/'.$paidOrder->id.'/edit')->assertOk();
    $this->get('/admin/inventory')->assertOk();
    $this->get('/admin/stock-movements')->assertOk();
    $this->get('/admin/raja-ongkir-shipping')->assertOk();

    // Forbidden pages
    $this->get('/admin/site-settings')->assertForbidden();
    $this->get('/admin/roles')->assertForbidden();
    $this->get('/admin/users')->assertForbidden();

    // Operational widget visible WITHOUT company revenue
    Livewire::test(KarimaStatsOverview::class)
        ->assertDontSee('Total Omzet Terverifikasi')
        ->assertSee('Perlu Verifikasi Transfer')
        ->assertSee('Varian Stok Menipis / Habis');

    // Can process paid order, cannot verify unpaid order
    Livewire::test(ListOrders::class)
        ->assertTableActionHidden('verifyPayment', $paymentSubmittedOrder)
        ->assertTableActionVisible('startProcessing', $paidOrder)
        ->callTableAction('startProcessing', $paidOrder);

    expect($paidOrder->refresh()->state)->toBe(OrderState::Processing);

    // Can view inventory, cannot restock/adjust stock
    Livewire::test(ListInventory::class)
        ->assertTableActionHidden('restock', $variant)
        ->assertTableActionHidden('adjustStock', $variant);

    // RajaOngkir shipping page is read-only: calling saveCouriers directly returns 403
    Livewire::test(RajaOngkirShipping::class)
        ->call('saveCouriers')
        ->assertForbidden();
});

test('customer support can moderate reviews but cannot delete reviews or mutate orders', function (): void {
    $this->seed(RbacSeeder::class);

    $cs = User::factory()->create(['role' => UserRole::Customer]);
    app(RbacService::class)->syncUserRoles($cs, [SystemRole::CustomerSupport->value]);

    $product = Product::query()->create(['slug' => 'khimar-cs', 'name' => ['id' => 'Khimar CS', 'en' => 'CS Khimar']]);
    $review = ProductReview::query()->create([
        'product_id' => $product->id,
        'author_name' => 'Hana',
        'summary' => 'Bahan adem sekali',
        'body' => 'Nyaman dipakai harian.',
        'rating' => 5,
        'state' => ReviewState::Pending,
    ]);
    $order = makeOrderForRbac(OrderState::PaymentSubmitted);

    $this->actingAs($cs);

    $this->get('/admin/product-reviews')->assertOk();
    $this->get('/admin/orders')->assertOk();
    $this->get('/admin/orders/'.$order->id.'/edit')->assertForbidden();
    $this->get('/admin/products/create')->assertForbidden();

    Livewire::test(ListProductReviews::class)
        ->assertTableActionVisible('approve', $review)
        ->callTableAction('approve', $review);

    expect($review->refresh()->state)->toBe(ReviewState::Approved)
        ->and(Gate::forUser($cs)->allows('delete', $review))->toBeFalse();
});

test('store manager can view site settings read-only and cannot save settings or access rbac roles', function (): void {
    $this->seed(RbacSeeder::class);

    $manager = User::factory()->create(['role' => UserRole::Customer]);
    app(RbacService::class)->syncUserRoles($manager, [SystemRole::StoreManager->value]);

    $this->actingAs($manager);

    $this->get('/admin/site-settings')->assertOk();
    $this->get('/admin/roles')->assertForbidden();
    $this->get('/admin/users')->assertOk();
    $this->get('/admin/users/create')->assertForbidden();

    Livewire::test(SiteSettingsPage::class)
        ->call('save')
        ->assertForbidden();
});

test('hard safety invariants prevent self deletion, super admin role deletion, and privilege escalation', function (): void {
    $this->seed(RbacSeeder::class);

    $superAdmin = User::factory()->create(['role' => UserRole::Admin]);
    app(RbacService::class)->syncUserRoles($superAdmin, [SystemRole::SuperAdmin->value]);

    $superAdminRole = Role::query()->where('name', SystemRole::SuperAdmin->value)->firstOrFail();

    // Super Admin cannot delete self or delete super_admin role
    expect(Gate::forUser($superAdmin)->allows('delete', $superAdmin))->toBeFalse()
        ->and(Gate::forUser($superAdmin)->allows('delete', $superAdminRole))->toBeFalse()
        ->and(Gate::forUser($superAdmin)->allows('create', Order::class))->toBeFalse()
        ->and(Gate::forUser($superAdmin)->allows('delete', StockMovement::class))->toBeFalse();

    expect(fn () => $superAdminRole->delete())->toThrow(DomainException::class);

    // Delegated user-manager (non-super-admin) cannot edit Super Admin or escalate any user to super_admin
    $hrRole = Role::query()->create([
        'name' => 'hr_admin',
        'display_name' => 'HR Admin',
        'guard_name' => 'web',
    ]);
    $hrRole->syncPermissions([
        PermissionName::PanelAccess->value,
        PermissionName::UsersView->value,
        PermissionName::UsersCreate->value,
        PermissionName::UsersUpdate->value,
        PermissionName::UsersAssignRoles->value,
    ]);

    $hrUser = User::factory()->create(['role' => UserRole::Customer]);
    app(RbacService::class)->syncUserRoles($hrUser, ['hr_admin']);

    expect(Gate::forUser($hrUser)->allows('update', $superAdmin))->toBeFalse()
        ->and(Gate::forUser($hrUser)->allows('delete', $superAdmin))->toBeFalse()
        ->and(Gate::forUser($hrUser)->allows('assignRoles', $superAdmin))->toBeFalse();

    $this->actingAs($hrUser);
    $this->get('/admin/users/'.$superAdmin->id.'/edit')->assertForbidden();

    // Crafted Livewire payload attempting to create a user with super_admin role is rejected by form validation
    Livewire::test(CreateUser::class)
        ->fillForm([
            'name' => 'Escalated User',
            'email' => 'escalate@example.com',
            'locale' => 'id',
            'password' => 'StrongPass123!',
            'rbac_roles' => [SystemRole::SuperAdmin->value],
        ])
        ->call('create')
        ->assertHasFormErrors(['rbac_roles.0']);

    expect(User::query()->where('email', 'escalate@example.com')->exists())->toBeFalse();

    // Service layer also independently blocks privilege escalation by non-super-admins
    $victim = User::factory()->create(['role' => UserRole::Customer]);
    expect(fn () => app(RbacService::class)->syncUserRoles($victim, [SystemRole::SuperAdmin->value], actor: $hrUser))
        ->toThrow(AuthorizationException::class);
});

test('super admin can manage custom roles and user role assignments via filament ui with full audit trail', function (): void {
    $this->seed(RbacSeeder::class);

    $superAdmin = User::factory()->create(['role' => UserRole::Admin]);
    app(RbacService::class)->syncUserRoles($superAdmin, [SystemRole::SuperAdmin->value]);

    $this->actingAs($superAdmin);

    $panelGroupKey = RoleForm::groupKey(PermissionName::PanelAccess->group());
    $inventoryGroupKey = RoleForm::groupKey(PermissionName::InventoryView->group());

    // Create custom role via Filament CreateRole page
    Livewire::test(CreateRole::class)
        ->fillForm([
            'display_name' => 'Staf Gudang',
            'name' => 'warehouse_staff',
            'description' => 'Khusus cek dan restock gudang.',
            'permission_groups' => [
                $panelGroupKey => [PermissionName::PanelAccess->value],
                $inventoryGroupKey => [
                    PermissionName::InventoryView->value,
                    PermissionName::InventoryAdjust->value,
                ],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $warehouseRole = Role::query()->where('name', 'warehouse_staff')->firstOrFail();
    expect($warehouseRole->hasPermissionTo(PermissionName::PanelAccess->value))->toBeTrue()
        ->and($warehouseRole->hasPermissionTo(PermissionName::InventoryAdjust->value))->toBeTrue()
        ->and($warehouseRole->hasPermissionTo(PermissionName::OrdersView->value))->toBeFalse();

    // Update role permissions via EditRole page
    Livewire::test(EditRole::class, ['record' => $warehouseRole->getRouteKey()])
        ->fillForm([
            'display_name' => 'Staf Gudang Senior',
            'permission_groups' => [
                $panelGroupKey => [PermissionName::PanelAccess->value],
                $inventoryGroupKey => [
                    PermissionName::InventoryView->value,
                    PermissionName::InventoryAdjust->value,
                    PermissionName::StockMovementsView->value,
                ],
            ],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($warehouseRole->refresh()->hasPermissionTo(PermissionName::StockMovementsView->value))->toBeTrue();

    // Assign custom role to a customer via the Pelanggan page -> elevates panel access & writes rbac activity log
    $staff = User::factory()->create(['role' => UserRole::Customer, 'email' => 'gudang@karimasyari.com']);

    Livewire::test(EditCustomer::class, ['record' => $staff->getRouteKey()])
        ->fillForm([
            'rbac_roles' => ['warehouse_staff'],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $staff->refresh();
    expect($staff->hasRole('warehouse_staff'))->toBeTrue()
        ->and($staff->role)->toBe(UserRole::Admin)
        ->and($staff->canAccessPanel(filament()->getPanel('admin')))->toBeTrue();

    $audit = Activity::query()
        ->where('log_name', 'rbac')
        ->where('subject_type', User::class)
        ->where('subject_id', $staff->id)
        ->latest('id')
        ->first();

    expect($audit)->not->toBeNull()
        ->and($audit?->causer_id)->toBe($superAdmin->id);

    // Revoke all roles via the Staf page -> downgrades to Customer & blocks /admin
    Livewire::test(EditUser::class, ['record' => $staff->getRouteKey()])
        ->fillForm([
            'rbac_roles' => [],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $staff->refresh();
    expect($staff->roles()->count())->toBe(0)
        ->and($staff->role)->toBe(UserRole::Customer);

    $this->actingAs($staff)->get('/admin')->assertRedirect('/admin/login');
});

test('staff with panel access bypass under construction mode and spatie route middleware works cleanly', function (): void {
    $this->seed(RbacSeeder::class);

    SiteSetting::current()->update(['under_construction' => true]);

    $customer = User::factory()->create(['role' => UserRole::Customer]);
    $marketing = User::factory()->create(['role' => UserRole::Customer]);
    app(RbacService::class)->syncUserRoles($marketing, [SystemRole::ContentMarketing->value]);

    // Customer is redirected to under-construction; staff can preview storefront
    $this->actingAs($customer)->get('/id')->assertRedirect('/id/under-construction');
    $this->actingAs($marketing)->get('/id')->assertOk();

    // Spatie middleware aliases are registered in bootstrap/app.php
    Route::middleware(['web', 'auth', 'permission:orders.export'])
        ->get('/_test-rbac-export', static fn (): string => 'ok');

    $this->actingAs($marketing)->get('/_test-rbac-export')->assertForbidden();

    $finance = User::factory()->create(['role' => UserRole::Customer]);
    app(RbacService::class)->syncUserRoles($finance, [SystemRole::Finance->value]);

    $this->actingAs($finance)->get('/_test-rbac-export')->assertOk();
});

test('edit order header actions enforce granular order permissions', function (): void {
    $this->seed(RbacSeeder::class);

    $ops = User::factory()->create(['role' => UserRole::Customer]);
    app(RbacService::class)->syncUserRoles($ops, [SystemRole::OrderFulfillment->value]);

    $cancelledPaidOrder = makeOrderForRbac(OrderState::Cancelled);
    $cancelledPaidOrder->forceFill(['paid_at' => now()])->save();

    $this->actingAs($ops);

    Livewire::test(EditOrder::class, ['record' => $cancelledPaidOrder->getRouteKey()])
        ->assertActionHidden('markRefunded');

    $finance = User::factory()->create(['role' => UserRole::Customer]);
    app(RbacService::class)->syncUserRoles($finance, [SystemRole::Finance->value]);
    $finance->givePermissionTo(PermissionName::OrdersUpdate->value);

    $this->actingAs($finance);

    Livewire::test(EditOrder::class, ['record' => $cancelledPaidOrder->getRouteKey()])
        ->assertActionVisible('markRefunded');
});
