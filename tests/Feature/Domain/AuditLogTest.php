<?php

use App\Enums\OrderState;
use App\Enums\PermissionName;
use App\Enums\SystemRole;
use App\Enums\UserRole;
use App\Filament\Resources\ActivityLogs\ActivityLogResource;
use App\Filament\Resources\ActivityLogs\Pages\ListActivityLogs;
use App\Filament\Resources\ActivityLogs\Pages\ViewActivityLog;
use App\Models\Activity;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderTransitionService;
use App\Services\RbacService;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

test('product changes are written to the central audit log with decoded translations and request context', function (): void {
    $product = Product::query()->create([
        'slug' => 'audit-smoke-product',
        'name' => ['id' => 'Abaya Awal', 'en' => 'Initial Abaya'],
        'weight' => 250,
    ]);

    $created = Activity::query()
        ->where('log_name', 'catalog')
        ->where('subject_type', Product::class)
        ->where('subject_id', $product->id)
        ->where('event', 'created')
        ->first();

    expect($created)->not->toBeNull()
        ->and($created?->description)->toContain('Produk dibuat')
        ->and($created?->subjectLabel())->toContain('Initial Abaya');

    $product->update(['name' => ['id' => 'Abaya Baru', 'en' => 'New Abaya']]);

    $updated = Activity::query()
        ->where('log_name', 'catalog')
        ->where('subject_type', Product::class)
        ->where('subject_id', $product->id)
        ->where('event', 'updated')
        ->latest('id')
        ->first();

    expect($updated)->not->toBeNull();

    $changes = $updated?->changes() ?? [];
    $old = $updated?->attribute_changes?->get('old') ?? [];
    $new = $updated?->attribute_changes?->get('attributes') ?? [];

    // Translatable JSON is decoded into nested arrays, not raw JSON strings.
    expect($old['name'] ?? null)->toBeArray()
        ->and($new['name'] ?? null)->toBeArray()
        ->and($changes)->toHaveKey('name');
});

test('order state transitions are recorded in the sales audit log', function (): void {
    $order = Order::query()->create([
        'code' => 'KRM-AUDIT'.strtoupper(bin2hex(random_bytes(3))),
        'customer_email' => 'audit@example.com',
        'customer_name' => 'Audit Customer',
        'state' => OrderState::Paid,
        'shipping_address' => ['street_line1' => 'Jl. Audit', 'city' => 'Bandung'],
        'subtotal' => 100000,
        'discount_total' => 0,
        'shipping_total' => 0,
        'grand_total' => 100000,
        'payment_method' => 'bank_transfer',
        'placed_at' => now(),
        'locale' => 'id',
    ]);

    app(OrderTransitionService::class)->markProcessing($order);

    $activity = Activity::query()
        ->where('log_name', 'sales')
        ->where('subject_type', Order::class)
        ->where('subject_id', $order->id)
        ->where('event', OrderState::Processing->value)
        ->first();

    expect($activity)->not->toBeNull()
        ->and($activity?->description)->toContain($order->code)
        ->and($activity?->eventLabel())->toBe(OrderState::Processing->label())
        ->and($activity?->getProperty('actor_type'))->toBe('admin');
});

test('audit log resource enforces the activity_log.view permission and blocks mutations', function (): void {
    $this->seed(RbacSeeder::class);

    $product = Product::query()->create([
        'slug' => 'audit-permission-product',
        'name' => ['id' => 'Produk Izin', 'en' => 'Permission Product'],
    ]);

    $activity = Activity::query()
        ->where('subject_type', Product::class)
        ->where('subject_id', $product->id)
        ->firstOrFail();

    $finance = User::factory()->create(['role' => UserRole::Customer]);
    app(RbacService::class)->syncUserRoles($finance, [SystemRole::Finance->value]);

    $customerSupport = User::factory()->create(['role' => UserRole::Customer]);
    app(RbacService::class)->syncUserRoles($customerSupport, [SystemRole::CustomerSupport->value]);

    // Finance does not hold activity_log.view
    $this->actingAs($finance);
    expect(Gate::allows('viewAny', Activity::class))->toBeFalse();
    $this->get('/admin/activity-logs')->assertForbidden();

    // Customer Support does not hold it either
    $this->actingAs($customerSupport);
    $this->get('/admin/activity-logs')->assertForbidden();

    $manager = User::factory()->create(['role' => UserRole::Customer]);
    app(RbacService::class)->syncUserRoles($manager, [SystemRole::StoreManager->value]);

    expect($manager->hasPermission(PermissionName::ActivityLogView->value))->toBeTrue()
        ->and(Gate::forUser($manager)->allows('viewAny', Activity::class))->toBeTrue()
        ->and(Gate::forUser($manager)->allows('view', $activity))->toBeTrue()
        ->and(Gate::forUser($manager)->allows('create', Activity::class))->toBeFalse()
        ->and(Gate::forUser($manager)->allows('update', $activity))->toBeFalse()
        ->and(Gate::forUser($manager)->allows('delete', $activity))->toBeFalse();

    $this->actingAs($manager);

    Livewire::test(ListActivityLogs::class)
        ->assertSuccessful()
        ->assertSee($activity->description);

    Livewire::test(ViewActivityLog::class, ['record' => $activity->getRouteKey()])
        ->assertSuccessful()
        ->assertSee($activity->description);

    expect(ActivityLogResource::canCreate())->toBeFalse()
        ->and(ActivityLogResource::canEdit($activity))->toBeFalse()
        ->and(ActivityLogResource::canDelete($activity))->toBeFalse();
});
