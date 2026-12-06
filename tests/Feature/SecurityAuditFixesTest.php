<?php

use App\Enums\OrderState;
use App\Enums\PermissionName;
use App\Enums\PromotionType;
use App\Enums\SystemRole;
use App\Enums\UserRole;
use App\Filament\Auth\AdminLogin;
use App\Filament\Resources\Products\Pages\ImportProducts;
use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Schemas\RoleForm;
use App\Models\Article;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\Role;
use App\Models\User;
use App\Services\BankTransferService;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Services\Media\AssetLibraryService;
use App\Services\OrderTransitionService;
use App\Services\RbacService;
use App\Services\SalesReportService;
use Carbon\CarbonImmutable;
use Database\Seeders\RbacSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

function makeAuditVariant(string $sku, int $stock = 10, int $price = 150000): ProductVariant
{
    $product = Product::query()->create([
        'slug' => 'audit-'.strtolower($sku),
        'name' => ['id' => 'Produk '.$sku, 'en' => 'Product '.$sku],
        'is_enabled' => true,
        'weight' => 300,
    ]);

    return ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => $sku,
        'name' => ['id' => 'Varian '.$sku, 'en' => 'Variant '.$sku],
        'price' => $price,
        'stock_on_hand' => $stock,
        'track_inventory' => true,
        'is_enabled' => true,
    ]);
}

test('filament admin login renders 200 and redirects 2FA-enabled admins to Fortify challenge before authenticating', function (): void {
    $admin = User::factory()->withTwoFactor()->create([
        'role' => UserRole::Admin,
    ]);

    $this->get('/admin/login')
        ->assertOk()
        ->assertSee('Karima Syari');

    Livewire::test(AdminLogin::class)
        ->fillForm([
            'email' => $admin->email,
            'password' => 'password',
        ])
        ->call('authenticate')
        ->assertRedirect(route('two-factor.login'));

    expect(auth()->guest())->toBeTrue()
        ->and(session('login.id'))->toBe($admin->id);
});

test('non-superadmin rbac managers cannot self-escalate, grant missing permissions, or mutate higher-privileged staff', function (): void {
    $this->seed(RbacSeeder::class);

    $roleAdminRole = Role::query()->create([
        'name' => 'sec_role_admin',
        'display_name' => 'Security Role Admin',
        'guard_name' => 'web',
        'is_system' => false,
    ]);
    $roleAdminRole->syncPermissions([
        PermissionName::PanelAccess->value,
        PermissionName::RolesView->value,
        PermissionName::RolesCreate->value,
        PermissionName::RolesUpdate->value,
        PermissionName::RolesDelete->value,
        PermissionName::UsersView->value,
    ]);

    $roleAdmin = User::factory()->create(['role' => UserRole::Customer]);
    app(RbacService::class)->syncUserRoles($roleAdmin, ['sec_role_admin']);

    $storeManagerRole = Role::query()->where('name', SystemRole::StoreManager->value)->firstOrFail();

    expect(Gate::forUser($roleAdmin)->allows('update', $roleAdminRole))->toBeFalse()
        ->and(Gate::forUser($roleAdmin)->allows('delete', $roleAdminRole))->toBeFalse()
        ->and(Gate::forUser($roleAdmin)->allows('update', $storeManagerRole))->toBeFalse()
        ->and(Gate::forUser($roleAdmin)->allows('delete', $storeManagerRole))->toBeFalse()
        ->and(fn () => $storeManagerRole->delete())->toThrow(DomainException::class);

    $this->actingAs($roleAdmin);

    $panelGroupKey = RoleForm::groupKey(PermissionName::PanelAccess->group());
    $inventoryGroupKey = RoleForm::groupKey(PermissionName::InventoryView->group());

    Livewire::test(CreateRole::class)
        ->fillForm([
            'display_name' => 'Rogue Role',
            'name' => 'rogue_role',
            'permission_groups' => [
                $panelGroupKey => [PermissionName::PanelAccess->value],
                $inventoryGroupKey => [PermissionName::InventoryAdjust->value],
            ],
        ])
        ->call('create')
        ->assertForbidden();

    expect(Role::query()->where('name', 'rogue_role')->exists())->toBeFalse();

    $hrRole = Role::query()->create([
        'name' => 'sec_hr_admin',
        'display_name' => 'HR Admin',
        'guard_name' => 'web',
    ]);
    $hrRole->syncPermissions([
        PermissionName::PanelAccess->value,
        PermissionName::UsersView->value,
        PermissionName::UsersUpdate->value,
        PermissionName::UsersAssignRoles->value,
    ]);

    $hrUser = User::factory()->create(['role' => UserRole::Customer]);
    app(RbacService::class)->syncUserRoles($hrUser, ['sec_hr_admin']);

    $manager = User::factory()->create(['role' => UserRole::Customer]);
    app(RbacService::class)->syncUserRoles($manager, [SystemRole::StoreManager->value]);

    expect(Gate::forUser($hrUser)->allows('update', $manager))->toBeFalse();
    expect(Gate::forUser($hrUser)->allows('assignRoles', $manager))->toBeFalse();
    expect(Gate::forUser($hrUser)->allows('assignRoles', $hrUser))->toBeFalse();

    expect(fn () => app(RbacService::class)->syncUserRoles($hrUser, ['sec_role_admin'], actor: $hrUser))
        ->toThrow(AuthorizationException::class);
    expect(fn () => app(RbacService::class)->syncUserRoles($manager, [], actor: $hrUser))
        ->toThrow(AuthorizationException::class);
});

test('import products locks stagedPath against livewire tampering and never deletes arbitrary storage paths', function (): void {
    Storage::fake('local');
    Storage::disk('local')->put('payment-receipts/victim.jpg', 'sensitive-receipt');

    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $this->actingAs($admin);

    expect(fn () => Livewire::test(ImportProducts::class)->set('stagedPath', 'payment-receipts/victim.jpg'))
        ->toThrow(CannotUpdateLockedPropertyException::class);

    Livewire::test(ImportProducts::class)
        ->call('resetPreview');

    Storage::disk('local')->assertExists('payment-receipts/victim.jpg');
});

test('checkout validates required shipping fields, isolates idempotency keys per session, enforces email canonical limits, and rejects zero-discount explicit coupons', function (): void {
    config()->set('services.rajaongkir.api_key', 'test-rajaongkir-key');

    $variantA = makeAuditVariant('SEC-A', stock: 20, price: 200000);
    $variantB = makeAuditVariant('SEC-B', stock: 20, price: 200000);

    // 1. Omitting shipping_courier / shipping_service fails HTTP validation
    $this->post('/api/cart/items', ['variant_id' => $variantA->id, 'quantity' => 1])->assertRedirect();

    $this->post('/id/checkout', [
        'customer_name' => 'Tanpa Ongkir',
        'customer_email' => 'tanpaongkir@example.com',
        'customer_phone' => '081234567890',
        'street_line1' => 'Jl. Tanpa Ongkir',
        'city' => 'Jakarta',
        'postal_code' => '12730',
    ])->assertSessionHasErrors(['rajaongkir_destination_id', 'shipping_courier', 'shipping_service']);

    expect(Order::query()->count())->toBe(0);

    // Switch off RajaOngkir API key for pure service-level unit checks below
    config()->set('services.rajaongkir.api_key', '');

    $cartService = app(CartService::class);
    $checkout = app(CheckoutService::class);

    // 2. Same idempotency_key from two different sessions creates 2 distinct orders
    $c1 = $cartService->resolve(null, 'idem-session-one');
    $cartService->addItem($c1, $variantA, 1);
    $c2 = $cartService->resolve(null, 'idem-session-two');
    $cartService->addItem($c2, $variantA, 1);

    $o1 = $checkout->placeOrder($c1, [
        'customer_email' => 'one@example.com',
        'customer_name' => 'One',
        'shipping_address' => ['street_line1' => 'Jl. 1', 'city' => 'Jakarta'],
        'session_id' => 'idem-session-one',
        'idempotency_key' => 'shared-key-123',
    ]);
    $o2 = $checkout->placeOrder($c2, [
        'customer_email' => 'two@example.com',
        'customer_name' => 'Two',
        'shipping_address' => ['street_line1' => 'Jl. 2', 'city' => 'Jakarta'],
        'session_id' => 'idem-session-two',
        'idempotency_key' => 'shared-key-123',
    ]);

    expect($o2->id)->not->toBe($o1->id);

    // 3. Gmail dot/plus canonicalization stops coupon abuse while per_customer_limit = 2 works cleanly
    Promotion::query()->create([
        'code' => 'ONCEONLY',
        'name' => 'Once Per Customer',
        'type' => PromotionType::FixedOrder,
        'discount_value' => 10000,
        'per_customer_limit' => 1,
        'is_active' => true,
    ]);

    $gCart1 = $cartService->resolve(null, 'gmail-1');
    $cartService->addItem($gCart1, $variantA, 1);
    $cartService->applyCoupon($gCart1, 'ONCEONLY');
    $checkout->placeOrder($gCart1, [
        'customer_email' => 'aisyah@gmail.com',
        'customer_name' => 'Aisyah',
        'shipping_address' => ['street_line1' => 'Jl. Gmail', 'city' => 'Jakarta'],
        'session_id' => 'gmail-1',
    ]);

    $gCart2 = $cartService->resolve(null, 'gmail-2');
    $cartService->addItem($gCart2, $variantA, 1);
    $cartService->applyCoupon($gCart2, 'ONCEONLY');

    expect(fn () => $checkout->placeOrder($gCart2, [
        'customer_email' => 'a.isyah+promo@gmail.com',
        'customer_name' => 'Aisyah Alias',
        'shipping_address' => ['street_line1' => 'Jl. Gmail', 'city' => 'Jakarta'],
        'session_id' => 'gmail-2',
    ]))->toThrow(DomainException::class);

    $gCart3 = $cartService->resolve(null, 'gmail-3');
    $cartService->addItem($gCart3, $variantA, 1);
    $cartService->applyCoupon($gCart3, 'ONCEONLY');

    expect(fn () => $checkout->placeOrder($gCart3, [
        'customer_email' => 'aisyah@googlemail.com',
        'customer_name' => 'Aisyah Googlemail',
        'shipping_address' => ['street_line1' => 'Jl. Gmail', 'city' => 'Jakarta'],
        'session_id' => 'gmail-3',
    ]))->toThrow(DomainException::class);

    Promotion::query()->create([
        'code' => 'TWICEONLY',
        'name' => 'Twice Per Customer',
        'type' => PromotionType::FixedOrder,
        'discount_value' => 10000,
        'per_customer_limit' => 2,
        'is_active' => true,
    ]);

    foreach (['multi-1', 'multi-2'] as $session) {
        $mc = $cartService->resolve(null, $session);
        $cartService->addItem($mc, $variantA, 1);
        $cartService->applyCoupon($mc, 'TWICEONLY');
        $checkout->placeOrder($mc, [
            'customer_email' => 'multi@example.com',
            'customer_name' => 'Multi User',
            'shipping_address' => ['street_line1' => 'Jl. Multi', 'city' => 'Jakarta'],
            'session_id' => $session,
        ]);
    }

    $mc3 = $cartService->resolve(null, 'multi-3');
    $cartService->addItem($mc3, $variantA, 1);
    $cartService->applyCoupon($mc3, 'TWICEONLY');

    expect(fn () => $checkout->placeOrder($mc3, [
        'customer_email' => 'multi@example.com',
        'customer_name' => 'Multi User',
        'shipping_address' => ['street_line1' => 'Jl. Multi', 'city' => 'Jakarta'],
        'session_id' => 'multi-3',
    ]))->toThrow(DomainException::class);

    // 4. Explicit coupon yielding Rp 0 discount is rejected without incrementing usage_count
    $prodPromo = Promotion::query()->create([
        'code' => 'ONLYB',
        'name' => 'Only Product B',
        'type' => PromotionType::SpecificProductsFixedItem,
        'discount_value' => 15000,
        'target_product_ids' => [$variantB->product_id],
        'is_active' => true,
    ]);

    $zeroCart = $cartService->resolve(null, 'zero-discount');
    $cartService->addItem($zeroCart, $variantA, 1);

    expect(fn () => $cartService->applyCoupon($zeroCart, 'ONLYB'))
        ->toThrow(DomainException::class);

    expect($prodPromo->refresh()->usage_count)->toBe(0);
});

test('polyglot receipt/asset uploads are neutralized, receipt URL rotation invalidates old links, stored XSS is stripped, and CSV formulas are escaped', function (): void {
    Storage::fake('local');
    Storage::fake('public');

    // 1. Receipt extension comes from MIME, not filename; re-upload invalidates previous signed URL
    $variant = makeAuditVariant('FILE-1');
    $cart = app(CartService::class)->resolve(null, 'file-session');
    app(CartService::class)->addItem($cart, $variant, 1);

    $order = app(CheckoutService::class)->placeOrder($cart, [
        'customer_email' => 'file@example.com',
        'customer_name' => '=CMD|\' /C calc\'!A0',
        'shipping_address' => ['street_line1' => 'Jl. File', 'city' => 'Jakarta'],
        'session_id' => 'file-session',
    ]);

    $bankTransfer = app(BankTransferService::class);

    expect(fn () => $bankTransfer->uploadReceipt($order, UploadedFile::fake()->image('shell.php'), 'local'))
        ->toThrow(DomainException::class);

    $first = $bankTransfer->uploadReceipt($order, UploadedFile::fake()->image('proof.jpg'), 'local');
    expect($first->payment_receipt_path)->toEndWith('.jpg')
        ->not->toEndWith('.php');

    $firstUrl = $first->paymentReceiptUrl();
    expect($firstUrl)->not->toBeNull();
    $this->get($firstUrl)->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    $this->travel(61)->seconds();

    $rejected = app(OrderTransitionService::class)->rejectPaymentReceipt(
        order: $first,
        reason: 'Bukti tidak terbaca',
        actor: User::factory()->create(),
    );

    $second = $bankTransfer->uploadReceipt($rejected, UploadedFile::fake()->image('second.png'), 'local');
    expect($second->payment_receipt_path)->toEndWith('.png');
    $this->get($firstUrl)->assertForbidden();

    // 2. AssetLibraryService blocks dangerous non-whitelisted MIME uploads (text/html)
    $htmlUpload = UploadedFile::fake()->createWithContent('xss.html', '<script>alert(1)</script>');
    expect(fn () => app(AssetLibraryService::class)->storeUpload($htmlUpload, 'public'))
        ->toThrow(RuntimeException::class);

    // 3. Storefront controllers strip <script> from stored HTML
    Product::query()->create([
        'slug' => 'xss-product',
        'name' => ['id' => 'Produk XSS', 'en' => 'XSS Product'],
        'description' => ['id' => '<p>Aman</p><script>alert(1)</script>', 'en' => '<p>Safe</p><script>alert(1)</script>'],
        'is_enabled' => true,
    ]);
    Article::query()->create([
        'slug' => 'xss-article',
        'title' => 'Artikel Aman',
        'body' => '<p>Konten</p><script>alert(1)</script>',
        'is_published' => true,
        'published_at' => now(),
    ]);

    $this->get('/id/products/xss-product')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('product.description', fn (string $desc): bool => str_contains($desc, 'Aman') && ! str_contains($desc, '<script')));

    $this->get('/id/blog/xss-article')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('article.body', fn (string $body): bool => str_contains($body, 'Konten') && ! str_contains($body, '<script')));

    // 4. SalesReportService escapes formula injection characters in CSV exports
    $order->update(['state' => OrderState::Paid]);
    $csv = app(SalesReportService::class)->csvRows(
        CarbonImmutable::now('Asia/Jakarta')->subDay(),
        CarbonImmutable::now('Asia/Jakarta')->addDay(),
        [OrderState::Paid],
    );

    expect($csv[1][2])->toStartWith("'=CMD");
});
