<?php

use App\Enums\OrderState;
use App\Enums\SystemRole;
use App\Enums\UserRole;
use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Filament\Resources\Orders\Schemas\OrderForm;
use App\Models\Activity;
use App\Models\Address;
use App\Models\Order;
use App\Models\User;
use App\Services\RbacService;
use Database\Seeders\RbacSeeder;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

/**
 * @param  array<string, mixed>  $attributes
 */
function makeBuyerShippingAddress(User $user, array $attributes = []): Address
{
    return Address::query()->create([
        'user_id' => $user->id,
        'full_name' => $attributes['full_name'] ?? $user->name,
        'phone' => $attributes['phone'] ?? '081234567891',
        'street_line1' => $attributes['street_line1'] ?? 'Jl. Mawar No. 1',
        'street_line2' => $attributes['street_line2'] ?? null,
        'city' => $attributes['city'] ?? 'Bandung',
        'province' => $attributes['province'] ?? 'Jawa Barat',
        'postal_code' => $attributes['postal_code'] ?? '40111',
        'country_code' => 'ID',
        'rajaongkir_destination_id' => $attributes['rajaongkir_destination_id'] ?? '1234',
        'is_default_shipping' => $attributes['is_default_shipping'] ?? false,
        'is_default_billing' => false,
        ...$attributes,
    ]);
}

/**
 * @param  array<string, mixed>  $attributes
 * @param  array<string, mixed>|null  $shippingAddress
 */
function makeOrderForBuyerShipping(?User $user = null, array $attributes = [], ?array $shippingAddress = null): Order
{
    return Order::query()->create([
        'code' => 'KRM-SHIP-'.strtoupper(bin2hex(random_bytes(4))),
        'user_id' => $user?->id,
        'customer_email' => $attributes['customer_email'] ?? $user?->email ?? 'guest@example.com',
        'customer_name' => $attributes['customer_name'] ?? $user?->name ?? 'Tamu',
        'customer_phone' => '081200000000',
        'state' => OrderState::Paid,
        'shipping_address' => $shippingAddress ?? [
            'full_name' => $user?->name ?? 'Tamu',
            'phone' => '081200000000',
            'street_line1' => 'Jl. Snapshot No. 1',
            'city' => 'Jakarta',
            'province' => 'DKI Jakarta',
            'postal_code' => '12345',
            'country_code' => 'ID',
            'rajaongkir_destination_id' => '9999',
        ],
        'shipping_courier' => 'jne',
        'shipping_service' => 'REG',
        'shipping_etd' => '2-3 hari',
        'shipping_tracking_number' => 'JNE123',
        'subtotal' => 100000,
        'discount_total' => 0,
        'shipping_total' => 20000,
        'grand_total' => 120000,
        'placed_at' => now(),
        'locale' => 'id',
        ...$attributes,
    ]);
}

test('buyer scope and order relationships distinguish customers from staff', function (): void {
    $buyer = User::factory()->create(['role' => UserRole::Customer]);
    $staff = User::factory()->create(['role' => UserRole::Admin]);
    $address = makeBuyerShippingAddress($buyer);
    $order = makeOrderForBuyerShipping($buyer);

    expect($buyer->isCustomer())->toBeTrue()
        ->and($buyer->isStaff())->toBeFalse()
        ->and($staff->isStaff())->toBeTrue()
        ->and($staff->isCustomer())->toBeFalse()
        ->and(User::query()->customers()->pluck('id')->all())->toContain($buyer->id)->not->toContain($staff->id)
        ->and(User::query()->staff()->pluck('id')->all())->toContain($staff->id)->not->toContain($buyer->id)
        ->and($order->user?->is($buyer))->toBeTrue()
        ->and($order->hasBuyer())->toBeTrue()
        ->and($order->isGuestOrder())->toBeFalse()
        ->and($order->buyerAddresses()->pluck('id')->all())->toBe([$address->id]);

    $guestOrder = makeOrderForBuyerShipping();

    expect($guestOrder->isGuestOrder())->toBeTrue()
        ->and($guestOrder->user)->toBeNull()
        ->and($guestOrder->buyerAddresses()->count())->toBe(0);
});

test('saved address options only include addresses owned by the order buyer', function (): void {
    $buyer = User::factory()->create(['role' => UserRole::Customer]);
    $otherCustomer = User::factory()->create(['role' => UserRole::Customer]);

    $buyerAddress = makeBuyerShippingAddress($buyer, ['is_default_shipping' => true]);
    $otherAddress = makeBuyerShippingAddress($otherCustomer);

    $order = makeOrderForBuyerShipping(
        $buyer,
        [],
        OrderForm::addressSnapshot($buyerAddress),
    );

    $options = OrderForm::buyerAddressOptions($order);

    expect($options)->toHaveKey($buyerAddress->id)
        ->and($options)->not->toHaveKey($otherAddress->id)
        ->and(OrderForm::matchingBuyerAddressId($order))->toBe((string) $buyerAddress->id);

    $staffOrder = makeOrderForBuyerShipping(
        User::factory()->create(['role' => UserRole::Admin]),
    );

    expect(OrderForm::buyerAddressOptions($staffOrder))->toBe([])
        ->and(OrderForm::buyerAddressOptions(makeOrderForBuyerShipping()))->toBe([]);
});

test('edit order shows buyer profile and shipping snapshot to authorized staff', function (): void {
    $this->seed(RbacSeeder::class);

    $admin = User::factory()->create(['role' => UserRole::Admin]);
    app(RbacService::class)->syncUserRoles($admin, [SystemRole::SuperAdmin->value]);

    $buyer = User::factory()->create([
        'role' => UserRole::Customer,
        'name' => 'Aisyah Buyer',
        'email' => 'aisyah.buyer@example.com',
        'phone' => '081298765432',
    ]);
    $address = makeBuyerShippingAddress($buyer);
    $order = makeOrderForBuyerShipping($buyer, [], OrderForm::addressSnapshot($address));

    $this->actingAs($admin);

    Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])
        ->assertFormFieldExists('buyer_address_id')
        ->assertSee('Aisyah Buyer')
        ->assertSee('aisyah.buyer@example.com')
        ->assertSee('081298765432')
        ->assertSee('Alamat Pengiriman (Snapshot Pesanan)')
        ->assertSee('Jl. Mawar No. 1')
        ->assertSee('Bandung')
        ->assertFormFieldExists('shipping_tracking_number');
});

test('staff can align order shipping with a saved buyer address and the change is audited', function (): void {
    $this->seed(RbacSeeder::class);

    $admin = User::factory()->create(['role' => UserRole::Admin]);
    app(RbacService::class)->syncUserRoles($admin, [SystemRole::SuperAdmin->value]);

    $buyer = User::factory()->create(['role' => UserRole::Customer]);
    $oldAddress = makeBuyerShippingAddress($buyer);
    $newAddress = makeBuyerShippingAddress($buyer, [
        'street_line1' => 'Jl. Baru No. 9',
        'city' => 'Surabaya',
        'province' => 'Jawa Timur',
        'postal_code' => '60234',
    ]);
    $order = makeOrderForBuyerShipping($buyer, [], OrderForm::addressSnapshot($oldAddress));

    $this->actingAs($admin);

    Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])
        ->fillForm(['buyer_address_id' => (string) $newAddress->id])
        ->call('save')
        ->assertHasNoFormErrors();

    $order->refresh();

    expect($order->shipping_address['street_line1'])->toBe('Jl. Baru No. 9')
        ->and($order->shipping_address['city'])->toBe('Surabaya')
        ->and($order->shipping_address['postal_code'])->toBe('60234');

    $activity = Activity::query()
        ->where('log_name', 'sales')
        ->where('subject_type', Order::class)
        ->where('subject_id', $order->id)
        ->where('event', 'updated')
        ->latest('id')
        ->first();

    $changes = $activity?->changes() ?? [];

    expect($activity)->not->toBeNull()
        ->and($changes)->toHaveKey('shipping_address')
        ->and($changes['shipping_address']['old'])->toContain('Bandung')
        ->and($changes['shipping_address']['new'])->toContain('Surabaya');
});

test('staff with order view but no user view cannot see staff buyer contact details', function (): void {
    $this->seed(RbacSeeder::class);

    $ops = User::factory()->create(['role' => UserRole::Customer]);
    app(RbacService::class)->syncUserRoles($ops, [SystemRole::OrderFulfillment->value]);

    $staffBuyer = User::factory()->create([
        'role' => UserRole::Admin,
        'name' => 'Staff Buyer',
        'email' => 'staff.buyer@example.com',
        'phone' => '081399998888',
    ]);
    $order = makeOrderForBuyerShipping($staffBuyer, [
        'customer_email' => 'contact.order@example.com',
        'customer_phone' => '081200000000',
    ]);

    $this->actingAs($ops);

    expect(Gate::forUser($ops)->allows('view', $staffBuyer))->toBeFalse()
        ->and(Gate::forUser($ops)->allows('update', $order))->toBeTrue();

    Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])
        ->assertFormFieldHidden('buyer_address_id')
        ->assertSee('Profil staf internal')
        ->assertDontSee('staff.buyer@example.com')
        ->assertDontSee('081399998888');
});

test('buyer cannot access the order management page', function (): void {
    $this->seed(RbacSeeder::class);

    $buyer = User::factory()->create(['role' => UserRole::Customer]);
    $order = makeOrderForBuyerShipping($buyer);

    $this->actingAs($buyer)
        ->get('/admin/orders/'.$order->id.'/edit')
        ->assertRedirect('/admin/login');
});

test('guest order page falls back to the shipping snapshot without a buyer account', function (): void {
    $this->seed(RbacSeeder::class);

    $admin = User::factory()->create(['role' => UserRole::Admin]);
    app(RbacService::class)->syncUserRoles($admin, [SystemRole::SuperAdmin->value]);

    $order = makeOrderForBuyerShipping();

    $this->actingAs($admin);

    Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])
        ->assertFormFieldHidden('buyer_address_id')
        ->assertSee('Pesanan tamu')
        ->assertSee('Jl. Snapshot No. 1')
        ->assertSee('Jakarta');
});
