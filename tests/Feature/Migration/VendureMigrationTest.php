<?php

use App\Enums\OrderState;
use App\Enums\ReviewState;
use App\Enums\UserRole;
use App\Models\Article;
use App\Models\Asset;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\HeroBanner;
use App\Models\NewsletterSubscription;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\ProductVariant;
use App\Models\SiteSetting;
use App\Models\User;
use App\Models\WishlistItem;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

function seedSimulatedVendureDatabase(): void
{
    config()->set('database.connections.vendure_test', [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
    ]);

    $schema = Schema::connection('vendure_test');

    $schema->create('asset', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('source');
        $table->string('preview')->nullable();
        $table->string('mimeType')->nullable();
        $table->integer('width')->nullable();
        $table->integer('height')->nullable();
        $table->integer('fileSize')->default(0);
    });

    $schema->create('collection', function (Blueprint $table): void {
        $table->id();
        $table->integer('parentId')->nullable();
        $table->integer('position')->default(0);
        $table->boolean('isPrivate')->default(false);
        $table->integer('featuredAssetId')->nullable();
    });

    $schema->create('collection_translation', function (Blueprint $table): void {
        $table->id();
        $table->integer('baseId');
        $table->string('languageCode');
        $table->string('name');
        $table->string('slug');
        $table->text('description')->nullable();
    });

    $schema->create('product', function (Blueprint $table): void {
        $table->id();
        $table->boolean('enabled')->default(true);
        $table->integer('featuredAssetId')->nullable();
        $table->integer('customFieldsWeight')->default(0);
        $table->integer('customFieldsLength')->nullable();
        $table->integer('customFieldsWidth')->nullable();
        $table->integer('customFieldsHeight')->nullable();
        $table->timestamp('deletedAt')->nullable();
    });

    $schema->create('product_translation', function (Blueprint $table): void {
        $table->id();
        $table->integer('baseId');
        $table->string('languageCode');
        $table->string('name');
        $table->string('slug');
        $table->text('description')->nullable();
    });

    $schema->create('product_variant', function (Blueprint $table): void {
        $table->id();
        $table->integer('productId');
        $table->string('sku');
        $table->boolean('enabled')->default(true);
        $table->string('trackInventory')->default('TRUE');
        $table->integer('featuredAssetId')->nullable();
        $table->integer('customFieldsWeight')->default(0);
        $table->timestamp('deletedAt')->nullable();
    });

    $schema->create('product_variant_translation', function (Blueprint $table): void {
        $table->id();
        $table->integer('baseId');
        $table->string('languageCode');
        $table->string('name');
    });

    $schema->create('product_variant_price', function (Blueprint $table): void {
        $table->id();
        $table->integer('variantId');
        $table->integer('price');
    });

    $schema->create('stock_level', function (Blueprint $table): void {
        $table->id();
        $table->integer('productVariantId');
        $table->integer('stockOnHand');
    });

    $schema->create('collection_product_variants_product_variant', function (Blueprint $table): void {
        $table->integer('collectionId');
        $table->integer('productVariantId');
    });

    $schema->create('user', function (Blueprint $table): void {
        $table->id();
        $table->string('identifier');
        $table->boolean('verified')->default(true);
    });

    $schema->create('authentication_method', function (Blueprint $table): void {
        $table->id();
        $table->integer('userId');
        $table->string('type')->default('NativeAuthenticationMethod');
        $table->string('passwordHash')->nullable();
    });

    $schema->create('role', function (Blueprint $table): void {
        $table->id();
        $table->string('code');
    });

    $schema->create('user_roles_user', function (Blueprint $table): void {
        $table->integer('userId');
        $table->integer('roleId');
    });
    $schema->create('customer', function (Blueprint $table): void {
        $table->id();
        $table->string('firstName');
        $table->string('lastName');
        $table->string('emailAddress');
        $table->string('phoneNumber')->nullable();
        $table->integer('userId')->nullable();
        $table->string('customFieldsRajaongkirdestinationid')->nullable();
        $table->timestamp('deletedAt')->nullable();
    });

    $schema->create('address', function (Blueprint $table): void {
        $table->id();
        $table->integer('customerId');
        $table->string('fullName');
        $table->string('phoneNumber')->nullable();
        $table->string('streetLine1');
        $table->string('streetLine2')->nullable();
        $table->string('city');
        $table->string('province')->nullable();
        $table->string('postalCode')->nullable();
        $table->boolean('defaultShippingAddress')->default(true);
        $table->boolean('defaultBillingAddress')->default(true);
        $table->string('customFieldsRajaongkirdestinationid')->nullable();
    });

    $schema->create('order', function (Blueprint $table): void {
        $table->id();
        $table->string('code');
        $table->string('state');
        $table->integer('customerId')->nullable();
        $table->integer('subTotalWithTax')->default(0);
        $table->integer('shippingWithTax')->default(0);
        $table->text('shippingAddress')->nullable();
        $table->integer('customFieldsPaymentreceiptid')->nullable();
        $table->timestamp('orderPlacedAt')->nullable();
        $table->timestamp('createdAt')->nullable();
    });

    $schema->create('order_line', function (Blueprint $table): void {
        $table->id();
        $table->integer('orderId');
        $table->integer('productVariantId');
        $table->integer('quantity');
        $table->integer('listPrice');
        $table->text('adjustments')->nullable();
    });

    $schema->create('article', function (Blueprint $table): void {
        $table->id();
        $table->string('slug');
        $table->string('title');
        $table->text('body');
        $table->boolean('isPublished')->default(true);
        $table->timestamp('createdAt')->nullable();
    });

    $schema->create('page', function (Blueprint $table): void {
        $table->id();
        $table->string('slug');
        $table->string('title');
        $table->text('body');
        $table->boolean('isPublished')->default(true);
    });

    $schema->create('hero_banner', function (Blueprint $table): void {
        $table->id();
        $table->string('imageUrl');
        $table->string('mobileImageUrl')->default('');
        $table->string('headline');
        $table->string('subtitle')->default('');
        $table->string('ctaText')->default('Shop');
        $table->string('ctaLink')->default('/collections/all');
        $table->boolean('isActive')->default(true);
        $table->integer('sortOrder')->default(0);
    });

    $schema->create('site_settings', function (Blueprint $table): void {
        $table->id();
        $table->boolean('underConstruction')->default(false);
        $table->timestamp('countdownDate')->nullable();
    });

    $schema->create('product_review', function (Blueprint $table): void {
        $table->id();
        $table->integer('productId');
        $table->integer('customerId')->nullable();
        $table->string('summary');
        $table->text('body');
        $table->integer('rating');
        $table->string('state')->default('approved');
    });
    $schema->create('wishlist_item', function (Blueprint $table): void {
        $table->id();
        $table->integer('customerId');
        $table->integer('productVariantId');
    });

    $schema->create('newsletter_subscription', function (Blueprint $table): void {
        $table->id();
        $table->string('email');
        $table->boolean('isVerified')->default(true);
    });

    $src = DB::connection('vendure_test');

    $src->table('asset')->insert([
        ['id' => 10, 'name' => 'abaya.jpg', 'source' => 'source/abaya.jpg', 'preview' => 'preview/abaya.jpg', 'mimeType' => 'image/jpeg', 'fileSize' => 12000],
        ['id' => 11, 'name' => 'receipt.jpg', 'source' => 'source/receipt.jpg', 'preview' => 'preview/receipt.jpg', 'mimeType' => 'image/jpeg', 'fileSize' => 8000],
    ]);

    $src->table('collection')->insert(['id' => 2, 'position' => 1, 'isPrivate' => false, 'featuredAssetId' => 10]);
    $src->table('collection_translation')->insert([
        ['baseId' => 2, 'languageCode' => 'id', 'name' => 'Abaya Eksklusif', 'slug' => 'abaya-eksklusif', 'description' => 'Koleksi Abaya'],
        ['baseId' => 2, 'languageCode' => 'en', 'name' => 'Exclusive Abaya', 'slug' => 'abaya-eksklusif', 'description' => 'Abaya Collection'],
    ]);

    $src->table('product')->insert(['id' => 5, 'enabled' => true, 'featuredAssetId' => 10, 'customFieldsWeight' => 450]);
    $src->table('product_translation')->insert([
        ['baseId' => 5, 'languageCode' => 'id', 'name' => 'Abaya Medina', 'slug' => 'abaya-medina', 'description' => 'Bahan premium'],
        ['baseId' => 5, 'languageCode' => 'en', 'name' => 'Medina Abaya', 'slug' => 'abaya-medina', 'description' => 'Premium fabric'],
    ]);

    $src->table('product_variant')->insert(['id' => 50, 'productId' => 5, 'sku' => 'MED-BLK-M', 'enabled' => true, 'trackInventory' => 'TRUE', 'customFieldsWeight' => 550]);
    $src->table('product_variant_translation')->insert([
        ['baseId' => 50, 'languageCode' => 'id', 'name' => 'Hitam - M'],
        ['baseId' => 50, 'languageCode' => 'en', 'name' => 'Black - M'],
    ]);
    $src->table('product_variant_price')->insert(['variantId' => 50, 'price' => 35000000]); // Rp 350.000 in minor units
    $src->table('stock_level')->insert(['productVariantId' => 50, 'stockOnHand' => 12]);
    $src->table('collection_product_variants_product_variant')->insert(['collectionId' => 2, 'productVariantId' => 50]);

    // Real bcrypt hash formatted with Node bcryptjs `$2b$` prefix for "RahasiaKarima123!"
    $nodeStyleBcryptHash = '$2b$'.substr(password_hash('RahasiaKarima123!', PASSWORD_BCRYPT), 4);

    $src->table('user')->insert(['id' => 100, 'identifier' => 'salma@karimasyari.com', 'verified' => true]);
    $src->table('authentication_method')->insert(['userId' => 100, 'type' => 'NativeAuthenticationMethod', 'passwordHash' => $nodeStyleBcryptHash]);
    $src->table('customer')->insert([
        'id' => 200,
        'firstName' => 'Salma',
        'lastName' => 'Azzahra',
        'emailAddress' => 'salma@karimasyari.com',
        'phoneNumber' => '081299988877',
        'userId' => 100,
        'customFieldsRajaongkirdestinationid' => '6186',
    ]);
    $src->table('address')->insert([
        'customerId' => 200,
        'fullName' => 'Salma Azzahra',
        'phoneNumber' => '081299988877',
        'streetLine1' => 'Jl. Kemang Timur No. 8',
        'city' => 'Jakarta Selatan',
        'province' => 'DKI Jakarta',
        'postalCode' => '12730',
        'customFieldsRajaongkirdestinationid' => '6186',
    ]);

    $src->table('order')->insert([
        'id' => 300,
        'code' => 'KRM-LEGACY012611010900',
        'state' => 'PaymentAuthorized',
        'customerId' => 200,
        'subTotalWithTax' => 70000000, // Rp 700.000
        'shippingWithTax' => 1800000, // Rp 18.000
        'shippingAddress' => json_encode(['fullName' => 'Salma Azzahra', 'city' => 'Jakarta Selatan']),
        'customFieldsPaymentreceiptid' => 11,
        'orderPlacedAt' => now()->subDays(5),
    ]);
    $src->table('order_line')->insert([
        'orderId' => 300,
        'productVariantId' => 50,
        'quantity' => 2,
        'listPrice' => 35000000,
    ]);

    $src->table('article')->insert(['id' => 1, 'slug' => 'inspirasi-syari', 'title' => 'Inspirasi Syari', 'body' => '<p>Konten</p>', 'isPublished' => true]);
    $src->table('page')->insert(['id' => 1, 'slug' => 'about', 'title' => 'Tentang Karima', 'body' => '<p>Profil</p>', 'isPublished' => true]);
    $src->table('hero_banner')->insert(['id' => 1, 'imageUrl' => 'https://media.karimasyari.com/hero.jpg', 'headline' => 'Eid Series']);
    $src->table('site_settings')->insert(['id' => 1, 'underConstruction' => false]);
    $src->table('product_review')->insert(['id' => 1, 'productId' => 5, 'customerId' => 200, 'summary' => 'Nyaman sekali', 'body' => 'Adem dipakai', 'rating' => 5, 'state' => 'approved']);
    $src->table('wishlist_item')->insert(['id' => 1, 'customerId' => 200, 'productVariantId' => 50]);
    $src->table('newsletter_subscription')->insert(['id' => 1, 'email' => 'salma@karimasyari.com', 'isVerified' => true]);

    // Legacy admin: user 101 holds the super-admin role, so it must map to UserRole::Admin.
    $src->table('user')->insert(['id' => 101, 'identifier' => 'admin@karimasyari.com', 'verified' => true]);
    $src->table('role')->insert(['id' => 1, 'code' => 'super-admin']);
    $src->table('user_roles_user')->insert(['userId' => 101, 'roleId' => 1]);
    $src->table('customer')->insert([
        'id' => 201,
        'firstName' => 'Admin',
        'lastName' => 'Karima',
        'emailAddress' => 'admin@karimasyari.com',
        'phoneNumber' => null,
        'userId' => 101,
    ]);

    // Duplicate review (product 5 by customer 200 again): must be skipped, not abort the migration.
    $src->table('product_review')->insert(['id' => 2, 'productId' => 5, 'customerId' => 200, 'summary' => 'Dup', 'body' => 'Dup', 'rating' => 4, 'state' => 'pending']);

    // Draft cart (state=AddingItems, recent): must migrate once, and re-running must not duplicate.
    $src->table('order')->insert([
        'id' => 301,
        'code' => 'KRM-DRAFT-301',
        'state' => 'AddingItems',
        'customerId' => 200,
        'subTotalWithTax' => 35000000,
        'shippingWithTax' => 0,
        'shippingAddress' => null,
        'customFieldsPaymentreceiptid' => null,
        'orderPlacedAt' => null,
        'createdAt' => now()->subDay(),
    ]);
    $src->table('order_line')->insert([
        'orderId' => 301,
        'productVariantId' => 50,
        'quantity' => 1,
        'listPrice' => 35000000,
    ]);
}

test('vendure etl supports dry-run, idempotent migration, bcrypt login compatibility, and 100% parity check', function (): void {
    seedSimulatedVendureDatabase();

    // 1. Dry run rolls back completely
    $this->artisan('karima:migrate-vendure --connection=vendure_test --dry-run')->assertSuccessful();
    expect(Product::query()->count())->toBe(0)
        ->and(Order::query()->count())->toBe(0);

    // 2. Real migration + re-run for idempotency
    $this->artisan('karima:migrate-vendure --connection=vendure_test')->assertSuccessful();
    $this->artisan('karima:migrate-vendure --connection=vendure_test')->assertSuccessful();

    // Verify catalog, minor-unit IDR conversion, and weights
    $product = Product::query()->where('slug', 'abaya-medina')->firstOrFail();
    $variant = ProductVariant::query()->where('sku', 'ABAYA-MEDINA-DEF')->firstOrFail();

    expect(Asset::query()->count())->toBe(2)
        ->and($product->getTranslation('name', 'id'))->toBe('Abaya Medina')
        ->and($product->getTranslation('name', 'en'))->toBe('Medina Abaya')
        ->and($product->weight)->toBe(450)
        ->and($variant->price)->toBe(350000)
        ->and($variant->stock_on_hand)->toBe(12)
        ->and($variant->effectiveWeight())->toBe(550);

    // Verify legacy Vendure $2b$ bcrypt hash works natively with Laravel Hash::check!
    $user = User::query()->where('email', 'salma@karimasyari.com')->firstOrFail();
    expect(Hash::check('RahasiaKarima123!', $user->password))->toBeTrue()
        ->and($user->rajaongkir_destination_id)->toBe('6186')
        ->and($user->addresses)->toHaveCount(1);

    // Verify order, state mapping, receipt path, and totals
    $order = Order::query()->where('code', 'KRM-LEGACY012611010900')->firstOrFail();
    expect($order->state)->toBe(OrderState::PaymentSubmitted)
        ->and($order->subtotal)->toBe(700000)
        ->and($order->shipping_total)->toBe(18000)
        ->and($order->grand_total)->toBe(718000)
        ->and($order->payment_receipt_path)->toBe('source/receipt.jpg')
        ->and($order->items)->toHaveCount(1);

    // Verify plugin data
    expect(Article::query()->count())->toBe(1)
        ->and(HeroBanner::query()->count())->toBe(1)
        ->and(ProductReview::query()->first()?->state)->toBe(ReviewState::Approved)
        ->and(WishlistItem::query()->count())->toBe(1)
        ->and(NewsletterSubscription::query()->count())->toBe(1)
        ->and(SiteSetting::current()->under_construction)->toBeFalse();

    // Admin role mapping from Vendure RBAC tables
    expect(User::query()->where('email', 'admin@karimasyari.com')->first()?->role)->toBe(UserRole::Admin);

    // Duplicate review skipped (unique product_id+user_id), draft cart migrated once then idempotent
    expect(ProductReview::query()->count())->toBe(1)
        ->and(Cart::query()->where('session_id', 'vendure-301')->count())->toBe(1)
        ->and(CartItem::query()->whereHas('cart', fn ($q) => $q->where('session_id', 'vendure-301'))->count())->toBe(1);

    // Legacy order gets a status-history origin entry (not duplicated on rerun)
    expect($order->statusHistories()->count())->toBe(1)
        ->and($order->statusHistories()->first()?->actor_type)->toBe('system')
        ->and($order->statusHistories()->first()?->to_state)->toBe(OrderState::PaymentSubmitted);

    // 3. Parity verification command passes 100%
    $this->artisan('karima:verify-migration --connection=vendure_test')->assertSuccessful();
});

it('migrates order_line.adjustments discounts and applied promotions idempotently', function (): void {
    seedSimulatedVendureDatabase();

    $v = DB::connection('vendure_test');
    $v->table('order')->insert([
        'id' => 302,
        'code' => 'KRM-DISCOUNT01',
        'state' => 'Delivered',
        'customerId' => 200,
        'subTotalWithTax' => 63000000, // Rp 700.000 gross - Rp 70.000 discount = Rp 630.000 net
        'shippingWithTax' => 1500000, // Rp 15.000
        'shippingAddress' => json_encode(['fullName' => 'Salma', 'city' => 'Bandung']),
        'orderPlacedAt' => '2026-11-02 10:00:00',
        'createdAt' => '2026-11-02 10:00:00',
    ]);
    $v->table('order_line')->insert([
        'id' => 402,
        'orderId' => 302,
        'productVariantId' => 100,
        'quantity' => 2,
        'listPrice' => 35000000,
        'adjustments' => json_encode([
            [
                'amount' => -7000000,
                'adjustmentSource' => 'PROMOTION:14',
                'description' => 'Promo Payday',
                'type' => 'DISTRIBUTED_ORDER_PROMOTION',
                'data' => ['itemDistribution' => [-3500000, -3500000]],
            ],
        ]),
    ]);

    $this->artisan('karima:migrate-vendure --connection=vendure_test')->assertSuccessful();
    $this->artisan('karima:migrate-vendure --connection=vendure_test')->assertSuccessful();

    $order = Order::query()->where('code', 'KRM-DISCOUNT01')->firstOrFail();
    expect($order->subtotal)->toBe(700000)
        ->and($order->discount_total)->toBe(70000)
        ->and($order->shipping_total)->toBe(15000)
        ->and($order->grand_total)->toBe(645000);

    $item = $order->items()->firstOrFail();
    expect($item->unit_price)->toBe(350000)
        ->and($item->discount_amount)->toBe(70000)
        ->and($item->line_total)->toBe(630000);

    expect($order->appliedPromotions)->toHaveCount(1);
    $applied = $order->appliedPromotions->first();
    expect($applied?->promotion_id)->toBeNull()
        ->and($applied?->name)->toBe('Promo Payday')
        ->and($applied?->bucket)->toBe('order')
        ->and($applied?->discount_amount)->toBe(70000);

    $this->artisan('karima:verify-migration --connection=vendure_test')->assertSuccessful();
});
