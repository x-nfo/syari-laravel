<?php

use App\Enums\OrderState;
use App\Enums\UserRole;
use App\Models\Asset;
use App\Models\Collection;
use App\Models\ColorSwatch;
use App\Models\OptionGroup;
use App\Models\OptionValue;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Catalog\ProductSpreadsheetSchema;
use App\Services\VendureMigrationService;
use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Feeds the ETL a small hand-built Vendure-shaped fixture (same table/column names as the legacy dump)
 * and asserts the resulting Karima rows, including the normalisations that matter in production:
 * id-only translations, duplicate/empty SKUs, soft-deleted rows, order state mapping and idempotency.
 */
beforeEach(function (): void {
    config([
        'database.connections.vendure_fixture' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => false,
        ],
    ]);

    $this->source = DB::connection('vendure_fixture');

    buildFixture($this->source);
});

function buildFixture(Connection $source): void
{
    $schema = $source->getSchemaBuilder();

    $schema->create('asset', function (Blueprint $t): void {
        $t->integer('id')->primary();
        $t->string('name');
        $t->string('type')->nullable();
        $t->string('mimeType')->nullable();
        $t->integer('width')->nullable();
        $t->integer('height')->nullable();
        $t->integer('fileSize')->nullable();
        $t->string('source');
        $t->string('preview')->nullable();
        $t->timestamp('createdAt')->nullable();
    });

    $schema->create('collection', function (Blueprint $t): void {
        $t->integer('id')->primary();
        $t->integer('parentId')->nullable();
        $t->integer('featuredAssetId')->nullable();
        $t->integer('position')->default(0);
        $t->boolean('isPrivate')->default(false);
        $t->boolean('isRoot')->default(false);
        $t->timestamp('createdAt')->nullable();
    });

    $schema->create('collection_translation', function (Blueprint $t): void {
        $t->integer('id')->primary();
        $t->integer('baseId');
        $t->string('languageCode');
        $t->string('name')->nullable();
        $t->string('slug')->nullable();
        $t->text('description')->nullable();
    });

    $schema->create('product', function (Blueprint $t): void {
        $t->integer('id')->primary();
        $t->integer('featuredAssetId')->nullable();
        $t->boolean('enabled')->default(true);
        $t->integer('customFieldsWeight')->default(0);
        $t->integer('customFieldsLength')->nullable();
        $t->integer('customFieldsWidth')->nullable();
        $t->integer('customFieldsHeight')->nullable();
        $t->timestamp('deletedAt')->nullable();
        $t->timestamp('createdAt')->nullable();
    });

    $schema->create('product_translation', function (Blueprint $t): void {
        $t->integer('id')->primary();
        $t->integer('baseId');
        $t->string('languageCode');
        $t->string('name')->nullable();
        $t->string('slug')->nullable();
        $t->text('description')->nullable();
    });

    $schema->create('product_asset', function (Blueprint $t): void {
        $t->integer('id')->primary();
        $t->integer('productId');
        $t->integer('assetId');
        $t->integer('position')->default(0);
    });

    $schema->create('collection_product_variants_product_variant', function (Blueprint $t): void {
        $t->integer('collectionId');
        $t->integer('productVariantId');
    });

    $schema->create('product_option_group', function (Blueprint $t): void {
        $t->integer('id')->primary();
        $t->integer('productId');
        $t->string('code');
    });

    $schema->create('product_option_group_translation', function (Blueprint $t): void {
        $t->integer('id')->primary();
        $t->integer('baseId');
        $t->string('languageCode');
        $t->string('name')->nullable();
    });

    $schema->create('product_option', function (Blueprint $t): void {
        $t->integer('id')->primary();
        $t->integer('groupId');
        $t->string('code');
    });

    $schema->create('product_option_translation', function (Blueprint $t): void {
        $t->integer('id')->primary();
        $t->integer('baseId');
        $t->string('languageCode');
        $t->string('name')->nullable();
    });

    $schema->create('product_variant', function (Blueprint $t): void {
        $t->integer('id')->primary();
        $t->integer('productId')->nullable();
        $t->string('sku');
        $t->string('trackInventory')->default('INHERIT');
        $t->boolean('enabled')->default(true);
        $t->integer('featuredAssetId')->nullable();
        $t->integer('customFieldsWeight')->default(0);
        $t->integer('customFieldsLength')->nullable();
        $t->integer('customFieldsWidth')->nullable();
        $t->integer('customFieldsHeight')->nullable();
        $t->timestamp('deletedAt')->nullable();
        $t->timestamp('createdAt')->nullable();
    });

    $schema->create('product_variant_translation', function (Blueprint $t): void {
        $t->integer('id')->primary();
        $t->integer('baseId');
        $t->string('languageCode');
        $t->string('name')->nullable();
    });

    $schema->create('product_variant_price', function (Blueprint $t): void {
        $t->integer('id')->primary();
        $t->integer('variantId');
        $t->bigInteger('price');
    });

    $schema->create('stock_level', function (Blueprint $t): void {
        $t->integer('id')->primary();
        $t->integer('productVariantId');
        $t->integer('stockOnHand');
    });

    $schema->create('product_variant_options_product_option', function (Blueprint $t): void {
        $t->integer('productVariantId');
        $t->integer('productOptionId');
    });

    $schema->create('customer', function (Blueprint $t): void {
        $t->integer('id')->primary();
        $t->string('firstName')->nullable();
        $t->string('lastName')->nullable();
        $t->string('phoneNumber')->nullable();
        $t->string('emailAddress')->nullable();
        $t->integer('userId')->nullable();
        $t->string('customFieldsRajaongkirdestinationid')->nullable();
        $t->timestamp('deletedAt')->nullable();
        $t->timestamp('createdAt')->nullable();
    });

    $schema->create('user', function (Blueprint $t): void {
        $t->integer('id')->primary();
        $t->string('identifier')->nullable();
        $t->boolean('verified')->default(false);
        $t->timestamp('deletedAt')->nullable();
    });

    $schema->create('authentication_method', function (Blueprint $t): void {
        $t->integer('id')->primary();
        $t->integer('userId')->nullable();
        $t->string('passwordHash')->nullable();
    });

    $schema->create('address', function (Blueprint $t): void {
        $t->integer('id')->primary();
        $t->integer('customerId')->nullable();
        $t->string('fullName')->nullable();
        $t->string('streetLine1')->nullable();
        $t->string('streetLine2')->nullable();
        $t->string('city')->nullable();
        $t->string('province')->nullable();
        $t->string('postalCode')->nullable();
        $t->string('phoneNumber')->nullable();
        $t->boolean('defaultShippingAddress')->default(false);
        $t->boolean('defaultBillingAddress')->default(false);
        $t->string('customFieldsRajaongkirdestinationid')->nullable();
    });

    $schema->create('order', function (Blueprint $t): void {
        $t->integer('id')->primary();
        $t->string('code');
        $t->string('state');
        $t->integer('customerId')->nullable();
        $t->integer('customFieldsPaymentreceiptid')->nullable();
        $t->text('shippingAddress');
        $t->text('couponCodes')->nullable();
        $t->bigInteger('subTotalWithTax')->default(0);
        $t->bigInteger('shippingWithTax')->default(0);
        $t->timestamp('orderPlacedAt')->nullable();
        $t->timestamp('createdAt')->nullable();
        $t->timestamp('updatedAt')->nullable();
    });

    $schema->create('order_line', function (Blueprint $t): void {
        $t->integer('id')->primary();
        $t->integer('orderId');
        $t->integer('productVariantId')->nullable();
        $t->integer('quantity')->default(1);
        $t->bigInteger('listPrice')->default(0);
        $t->text('adjustments')->nullable();
    });

    $schema->create('order_promotions_promotion', function (Blueprint $t): void {
        $t->integer('orderId');
        $t->integer('promotionId');
    });

    $schema->create('product_review', function (Blueprint $t): void {
        $t->integer('id')->primary();
        $t->integer('productId');
        $t->integer('customerId')->nullable();
        $t->string('summary');
        $t->text('body');
        $t->integer('rating');
        $t->string('state')->default('pending');
    });

    $schema->create('promotion', function (Blueprint $t): void {
        $t->integer('id')->primary();
        $t->string('couponCode')->nullable();
        $t->integer('usageLimit')->nullable();
        $t->integer('perCustomerUsageLimit')->nullable();
        $t->timestamp('startsAt')->nullable();
        $t->timestamp('endsAt')->nullable();
        $t->boolean('enabled')->default(false);
        $t->boolean('customFieldsIscleanedup')->default(false);
        $t->text('conditions')->nullable();
        $t->text('actions')->nullable();
        $t->timestamp('deletedAt')->nullable();
    });

    $schema->create('promotion_translation', function (Blueprint $t): void {
        $t->integer('baseId');
        $t->string('languageCode');
        $t->string('name');
        $t->text('description')->nullable();
    });

    $schema->create('article', function (Blueprint $t): void {
        $t->integer('id')->primary();
        $t->string('slug');
        $t->string('title');
        $t->text('body');
        $t->boolean('isPublished')->default(false);
        $t->timestamp('createdAt')->nullable();
        $t->timestamp('updatedAt')->nullable();
    });

    $schema->create('page', function (Blueprint $t): void {
        $t->integer('id')->primary();
        $t->string('slug');
        $t->string('title');
        $t->text('body');
        $t->boolean('isPublished')->default(false);
    });

    $schema->create('popup_banner', function (Blueprint $t): void {
        $t->integer('id')->primary();
        $t->string('title')->nullable();
        $t->text('description')->nullable();
        $t->string('imageUrl')->nullable();
        $t->string('linkUrl')->nullable();
        $t->timestamp('startDate')->nullable();
        $t->timestamp('endDate')->nullable();
        $t->string('frequency')->default('always');
        $t->integer('delay')->default(3);
        $t->boolean('isActive')->default(true);
    });

    $schema->create('site_settings', function (Blueprint $t): void {
        $t->integer('id')->primary();
        $t->boolean('underConstruction')->default(false);
        $t->timestamp('countdownDate')->nullable();
    });

    $schema->create('wishlist_item', function (Blueprint $t): void {
        $t->integer('id')->primary();
        $t->integer('customerId');
        $t->integer('productVariantId');
    });

    $source->table('asset')->insert(['id' => 1, 'name' => 'cover.webp', 'source' => 'source/aa/cover.webp', 'preview' => 'preview/aa/cover__preview.webp', 'mimeType' => 'image/webp', 'width' => 1200, 'height' => 1800, 'fileSize' => 1000]);

    $source->table('collection')->insert([
        ['id' => 1, 'parentId' => null, 'position' => 0, 'isRoot' => true, 'isPrivate' => false],
        ['id' => 2, 'parentId' => 1, 'position' => 0, 'isRoot' => false, 'isPrivate' => false],
        ['id' => 3, 'parentId' => 2, 'position' => 1, 'isRoot' => false, 'isPrivate' => false],
    ]);
    $source->table('collection_translation')->insert([
        ['id' => 1, 'baseId' => 1, 'languageCode' => 'en', 'name' => '__root_collection__', 'slug' => '__root_collection__'],
        ['id' => 2, 'baseId' => 2, 'languageCode' => 'en', 'name' => 'Abaya', 'slug' => 'abaya'],
        ['id' => 3, 'baseId' => 2, 'languageCode' => 'id', 'name' => '', 'slug' => ''],
        ['id' => 4, 'baseId' => 3, 'languageCode' => 'en', 'name' => 'Abaya Denim', 'slug' => 'abaya-denim'],
        ['id' => 5, 'baseId' => 3, 'languageCode' => 'id', 'name' => '', 'slug' => ''],
    ]);

    $source->table('product')->insert([
        ['id' => 1, 'featuredAssetId' => 1, 'enabled' => true, 'customFieldsWeight' => 500, 'deletedAt' => null],
        ['id' => 2, 'featuredAssetId' => null, 'enabled' => false, 'customFieldsWeight' => 0, 'deletedAt' => '2026-05-01 00:00:00'],
    ]);
    $source->table('product_translation')->insert([
        ['id' => 1, 'baseId' => 1, 'languageCode' => 'en', 'name' => 'Safa Series', 'slug' => 'safa', 'description' => '<p>Soft</p>'],
        ['id' => 2, 'baseId' => 1, 'languageCode' => 'id', 'name' => '', 'slug' => '', 'description' => ''],
        ['id' => 3, 'baseId' => 2, 'languageCode' => 'en', 'name' => 'Old Test', 'slug' => 'old-test', 'description' => 'x'],
    ]);
    $source->table('product_asset')->insert(['id' => 1, 'productId' => 1, 'assetId' => 1, 'position' => 0]);

    $source->table('product_option_group')->insert([
        ['id' => 1, 'productId' => 1, 'code' => 'color'],
        ['id' => 2, 'productId' => 1, 'code' => 'size'],
    ]);
    $source->table('product_option')->insert([
        ['id' => 1, 'groupId' => 1, 'code' => '#112233'],
        ['id' => 2, 'groupId' => 2, 'code' => 's'],
        ['id' => 3, 'groupId' => 2, 'code' => 'm'],
        ['id' => 4, 'groupId' => 1, 'code' => '#000000/#ffffff'],
    ]);

    $source->table('product_option_translation')->insert([
        ['id' => 1, 'baseId' => 1, 'languageCode' => 'en', 'name' => 'Teal'],
        ['id' => 2, 'baseId' => 4, 'languageCode' => 'en', 'name' => 'Nightfall'],
    ]);

    $source->table('product_variant')->insert([
        ['id' => 10, 'productId' => 1, 'sku' => 'sfa-s', 'enabled' => true, 'featuredAssetId' => 1, 'deletedAt' => null],
        ['id' => 11, 'productId' => 1, 'sku' => 'sfa-s', 'enabled' => true, 'featuredAssetId' => null, 'deletedAt' => null],
        ['id' => 12, 'productId' => 1, 'sku' => '', 'enabled' => true, 'featuredAssetId' => null, 'deletedAt' => null],
        ['id' => 13, 'productId' => 2, 'sku' => 'old-s', 'enabled' => true, 'featuredAssetId' => null, 'deletedAt' => '2026-05-01 00:00:00'],
    ]);
    $source->table('product_variant_translation')->insert([
        ['id' => 1, 'baseId' => 10, 'languageCode' => 'en', 'name' => 'Safa S'],
        ['id' => 2, 'baseId' => 11, 'languageCode' => 'en', 'name' => 'Safa S Duplicate'],
        ['id' => 3, 'baseId' => 12, 'languageCode' => 'en', 'name' => 'Safa No Sku'],
    ]);
    $source->table('product_variant_price')->insert([
        ['id' => 1, 'variantId' => 10, 'price' => 74900000],
        ['id' => 2, 'variantId' => 11, 'price' => 74900000],
        ['id' => 3, 'variantId' => 12, 'price' => 50000000],
        ['id' => 4, 'variantId' => 13, 'price' => 10000000],
    ]);
    $source->table('stock_level')->insert([
        ['id' => 1, 'productVariantId' => 10, 'stockOnHand' => 3],
        ['id' => 2, 'productVariantId' => 11, 'stockOnHand' => 2],
    ]);
    $source->table('product_variant_options_product_option')->insert([
        ['productVariantId' => 10, 'productOptionId' => 1],
        ['productVariantId' => 10, 'productOptionId' => 2],
        ['productVariantId' => 12, 'productOptionId' => 3],
    ]);

    $source->table('collection_product_variants_product_variant')->insert([
        ['collectionId' => 2, 'productVariantId' => 10],
    ]);

    $source->table('user')->insert([
        ['id' => 1, 'identifier' => 'buyer@example.com', 'verified' => true, 'deletedAt' => null],
    ]);
    $source->table('authentication_method')->insert([
        ['id' => 1, 'userId' => 1, 'passwordHash' => '$2b$12$abcdefghijklmnopqrstuvABCDEFGHIJKLMNOPQRSTUV'],
    ]);
    $source->table('customer')->insert([
        ['id' => 5, 'firstName' => 'Anggia', 'lastName' => 'Vella', 'phoneNumber' => '0812', 'emailAddress' => 'Buyer@Example.com', 'userId' => 1, 'customFieldsRajaongkirdestinationid' => '4819', 'deletedAt' => null],
        ['id' => 6, 'firstName' => 'Gone', 'lastName' => 'Customer', 'phoneNumber' => null, 'emailAddress' => 'gone@example.com', 'userId' => null, 'customFieldsRajaongkirdestinationid' => null, 'deletedAt' => '2026-05-01 00:00:00'],
    ]);
    $source->table('address')->insert([
        ['id' => 1, 'customerId' => 5, 'fullName' => 'Anggia Vella', 'streetLine1' => 'Jl Mawar', 'city' => 'BANDUNG', 'province' => 'JAWA BARAT', 'postalCode' => '40615', 'phoneNumber' => '0812', 'defaultShippingAddress' => true, 'customFieldsRajaongkirdestinationid' => '4819'],
        ['id' => 2, 'customerId' => 5, 'fullName' => 'Anggia Vella', 'streetLine1' => 'Jl Mawar', 'city' => 'BANDUNG', 'province' => 'JAWA BARAT', 'postalCode' => '40615', 'phoneNumber' => '0812', 'defaultShippingAddress' => false, 'customFieldsRajaongkirdestinationid' => null],
        ['id' => 3, 'customerId' => 6, 'fullName' => 'Gone', 'streetLine1' => 'Jl Hantu', 'city' => 'X', 'province' => null, 'postalCode' => '1', 'phoneNumber' => null, 'defaultShippingAddress' => false, 'customFieldsRajaongkirdestinationid' => null],
    ]);

    $source->table('order')->insert([
        ['id' => 100, 'code' => 'KRM-A', 'state' => 'Delivered', 'customerId' => 5, 'customFieldsPaymentreceiptid' => 1, 'shippingAddress' => json_encode(['fullName' => 'Anggia Vella', 'phoneNumber' => '0812', 'city' => 'BANDUNG']), 'couponCodes' => '["RAYA10"]', 'subTotalWithTax' => 69900000, 'shippingWithTax' => 1000000, 'orderPlacedAt' => '2026-06-02 17:45:26', 'createdAt' => '2026-06-02 10:00:00', 'updatedAt' => '2026-06-03 10:00:00'],
        ['id' => 101, 'code' => 'KRM-B', 'state' => 'Cancelled', 'customerId' => 5, 'customFieldsPaymentreceiptid' => null, 'shippingAddress' => json_encode([]), 'couponCodes' => '', 'subTotalWithTax' => 50000000, 'shippingWithTax' => 0, 'orderPlacedAt' => null, 'createdAt' => '2026-07-01 10:00:00', 'updatedAt' => '2026-07-02 10:00:00'],
        ['id' => 102, 'code' => 'KRM-CART', 'state' => 'AddingItems', 'customerId' => null, 'customFieldsPaymentreceiptid' => null, 'shippingAddress' => json_encode([]), 'couponCodes' => '["RAYA10"]', 'subTotalWithTax' => 0, 'shippingWithTax' => 0, 'orderPlacedAt' => null, 'createdAt' => now()->subMinutes(5)->toDateTimeString(), 'updatedAt' => now()->subMinutes(5)->toDateTimeString()],
    ]);
    $source->table('order_line')->insert([
        ['id' => 1, 'orderId' => 100, 'productVariantId' => 10, 'quantity' => 1, 'listPrice' => 74900000, 'adjustments' => json_encode([['amount' => -5000000, 'description' => 'Raya 50k', 'type' => 'PROMOTION']])],
        ['id' => 2, 'orderId' => 101, 'productVariantId' => 13, 'quantity' => 1, 'listPrice' => 50000000, 'adjustments' => null],
        ['id' => 3, 'orderId' => 102, 'productVariantId' => 10, 'quantity' => 2, 'listPrice' => 74900000, 'adjustments' => null],
    ]);
    $source->table('order_promotions_promotion')->insert([
        ['orderId' => 100, 'promotionId' => 1],
    ]);

    $source->table('promotion')->insert([
        [
            'id' => 1,
            'couponCode' => 'raya10',
            'usageLimit' => 100,
            'perCustomerUsageLimit' => 2,
            'enabled' => true,
            'customFieldsIscleanedup' => true,
            'conditions' => json_encode([['code' => 'minimum_order_amount', 'args' => [['name' => 'amount', 'value' => '20000000']]]]),
            'actions' => json_encode([['code' => 'order_fixed_discount', 'args' => [['name' => 'discount', 'value' => '5000000']]]]),
        ],
        [
            'id' => 2,
            'couponCode' => 'FREEONGKIR',
            'usageLimit' => 50,
            'perCustomerUsageLimit' => 1,
            'enabled' => false,
            'customFieldsIscleanedup' => false,
            'conditions' => json_encode([]),
            'actions' => json_encode([['code' => 'free_shipping', 'args' => []]]),
        ],
    ]);
    $source->table('promotion_translation')->insert([
        ['baseId' => 1, 'languageCode' => 'en', 'name' => 'Raya 50k Off', 'description' => 'Diskon Raya'],
        ['baseId' => 2, 'languageCode' => 'en', 'name' => 'Free Ongkir', 'description' => 'Gratis Ongkir'],
    ]);

    $source->table('article')->insert(['id' => 1, 'slug' => 'hello', 'title' => 'Hello', 'body' => '<p>World</p>', 'isPublished' => true, 'createdAt' => '2026-03-01 00:00:00', 'updatedAt' => '2026-03-01 00:00:00']);
    $source->table('popup_banner')->insert(['id' => 1, 'title' => 'Promo', 'imageUrl' => 'https://x/y.jpg', 'frequency' => 'always', 'delay' => 3, 'isActive' => true]);
    $source->table('site_settings')->insert(['id' => 1, 'underConstruction' => false, 'countdownDate' => null]);
    $source->table('wishlist_item')->insert([
        ['id' => 1, 'customerId' => 5, 'productVariantId' => 10],
        ['id' => 2, 'customerId' => 6, 'productVariantId' => 10],
    ]);
}

it('migrates the fixture into karima tables and reports parity', function (): void {
    $counts = app(VendureMigrationService::class)->migrate('vendure_fixture');

    expect($counts['products'])->toBe(2)
        ->and($counts['variants'])->toBe(4)
        ->and($counts['orders'])->toBe(2)
        ->and($counts['carts'])->toBe(1)
        ->and($counts['customers'])->toBe(1);

    $product = Product::where('vendure_id', '1')->firstOrFail();
    expect($product->slug)->toBe('safa')
        ->and($product->getTranslations('name'))->toBe(['id' => 'Safa Series', 'en' => 'Safa Series'])
        ->and($product->getTranslations('description'))->toBe(['id' => '<p>Soft</p>', 'en' => '<p>Soft</p>'])
        ->and((int) $product->weight)->toBe(500);

    $softDeleted = Product::withTrashed()->where('vendure_id', '2')->firstOrFail();
    expect($softDeleted->trashed())->toBeTrue();

    expect(Collection::where('vendure_id', '2')->firstOrFail()->getTranslations('name'))->toBe(['id' => 'Abaya', 'en' => 'Abaya']);
    expect(Collection::where('vendure_id', '1')->exists())->toBeFalse();
    expect(Collection::where('vendure_id', '3')->firstOrFail()->parent_id)
        ->toBe(Collection::where('vendure_id', '2')->value('id'));

    $skus = ProductVariant::whereIn('vendure_id', ['10', '11', '12'])->pluck('sku', 'vendure_id');
    expect($skus['10'])->toBe('SAFA-TEAL-S')
        ->and($skus['11'])->toBe('SAFA-DEF')
        ->and($skus['12'])->toBe('SAFA-M');

    $variant = ProductVariant::where('vendure_id', '10')->firstOrFail();
    expect((int) $variant->price)->toBe(749000)
        ->and((int) $variant->stock_on_hand)->toBe(3)
        ->and($variant->getTranslations('name'))->toBe(['id' => 'Safa S', 'en' => 'Safa S']);

    expect(DB::table('option_value_product_variant')->count())->toBe(3);
    expect(DB::table('product_assets')->count())->toBe(1);

    // Media Library links + alt text seeded from the legacy asset name
    $asset = Asset::query()->where('vendure_id', '1')->firstOrFail();
    expect($product->image_asset_id)->toBe($asset->id)
        ->and($asset->getTranslation('alt_text', 'id'))->toBe('cover.webp')
        ->and($variant->image_asset_id)->toBe($asset->id);

    $customer = User::where('vendure_customer_id', '5')->firstOrFail();
    expect($customer->role)->toBe(UserRole::Customer)
        ->and($customer->email)->toBe('buyer@example.com')
        ->and($customer->has_password)->toBeTrue()
        ->and($customer->password)->toStartWith('$2y$')
        ->and($customer->email_verified_at)->not->toBeNull();

    expect(User::where('vendure_customer_id', '6')->exists())->toBeFalse();

    $delivered = Order::where('vendure_id', '100')->firstOrFail();
    expect($delivered->state)->toBe(OrderState::Delivered)
        ->and((int) $delivered->grand_total)->toBe(709000)
        ->and($delivered->items()->count())->toBe(1)
        ->and($delivered->payment_receipt_path)->toBe('source/aa/cover.webp')
        ->and($delivered->paid_at)->not->toBeNull()
        ->and($delivered->delivered_at)->not->toBeNull();

    $cancelled = Order::where('vendure_id', '101')->firstOrFail();
    expect($cancelled->state)->toBe(OrderState::Cancelled)
        ->and($cancelled->cancelled_at)->not->toBeNull()
        ->and($cancelled->items()->count())->toBe(1);

    expect(Order::where('vendure_id', '102')->exists())->toBeFalse();
    expect(DB::table('carts')->where('session_id', 'vendure-102')->exists())->toBeTrue();
    expect(DB::table('carts')->where('session_id', 'vendure-102')->value('coupon_code'))->toBe('RAYA10');
    expect((int) DB::table('cart_items')->value('quantity'))->toBe(2);

    expect(DB::table('wishlist_items')->count())->toBe(1);
    expect(DB::table('promotions')->count())->toBe(2);
    expect($delivered->discount_total)->toBe(50000)
        ->and($delivered->subtotal)->toBe(749000)
        ->and($delivered->grand_total)->toBe(709000)
        ->and($delivered->coupon_code)->toBe('RAYA10')
        ->and($delivered->appliedPromotions()->count())->toBe(1);
    expect(DB::table('stock_movements')->count())->toBeGreaterThan(0);

    $checks = app(VendureMigrationService::class)->verify('vendure_fixture');
    expect($checks['products']['match'])->toBeTrue()
        ->and($checks['variants']['match'])->toBeTrue()
        ->and($checks['orders']['match'])->toBeTrue()
        ->and($checks['orders_revenue_idr']['match'])->toBeTrue()
        ->and($checks['promotions']['match'])->toBeTrue()
        ->and($checks['stock_movements']['match'])->toBeTrue();
});

it('is idempotent across repeated runs', function (): void {
    $service = app(VendureMigrationService::class);

    $service->migrate('vendure_fixture');
    $service->migrate('vendure_fixture');

    expect(Product::withTrashed()->whereNotNull('vendure_id')->count())->toBe(2)
        ->and(ProductVariant::withTrashed()->whereNotNull('vendure_id')->count())->toBe(4)
        ->and(Order::whereNotNull('vendure_id')->count())->toBe(2)
        ->and(DB::table('order_items')->count())->toBe(2)
        ->and(Collection::whereNotNull('vendure_id')->count())->toBe(2);
});

it('exports the legacy catalog as import-ready rows without touching karima tables', function (): void {
    $rows = iterator_to_array(app(VendureMigrationService::class)->exportCatalogRows('vendure_fixture'), false);

    expect($rows)->toHaveCount(3)
        ->and(Product::withTrashed()->count())->toBe(0)
        ->and(ProductVariant::withTrashed()->count())->toBe(0);

    $headers = ProductSpreadsheetSchema::headers();
    expect($rows[0])->toHaveCount(count($headers));

    $row = array_combine($headers, $rows[0]);
    expect($row['product_slug'])->toBe('safa')
        ->and($row['name_en'])->toBe('Safa Series')
        ->and($row['name_id'])->toBe('Safa Series')
        ->and($row['description_id'])->toBe('<p>Soft</p>')
        ->and($row['variant_sku'])->toBe('SAFA-TEAL-S')
        ->and($row['price_idr'])->toBe(749000)
        ->and($row['stock_on_hand'])->toBe(3)
        ->and($row['collections'])->toBe('abaya')
        ->and($row['image_path'])->toBe('preview/aa/cover__preview.webp')
        ->and($row['option1_display_type'])->toBe('color_swatch');

    $skus = array_map(static fn (array $r): string => (string) $r[array_search('variant_sku', $headers, true)], $rows);
    expect(array_values(array_unique($skus)))->toBe($skus);

    $withDeleted = iterator_to_array(app(VendureMigrationService::class)->exportCatalogRows('vendure_fixture', true, true), false);
    expect($withDeleted)->toHaveCount(4);
});

it('does not hand a slug already taken by an imported karima collection to a product', function (): void {
    Collection::create(['slug' => 'safa', 'name' => ['en' => 'Safa'], 'sort_order' => 0, 'is_active' => true]);

    $rows = iterator_to_array(app(VendureMigrationService::class)->exportCatalogRows('vendure_fixture'), false);
    $headers = ProductSpreadsheetSchema::headers();

    expect($rows[0][array_search('product_slug', $headers, true)])->toBe('safa-2');
});

it('seeds color swatches from vendure hex option codes during taxonomy migration', function (): void {
    $counts = app(VendureMigrationService::class)->migrateTaxonomy('vendure_fixture');

    expect($counts['color_swatches'])->toBe(2);

    $teal = ColorSwatch::where('code', 'teal')->firstOrFail();
    expect($teal->colors)->toBe(['#112233'])
        ->and($teal->hex)->toBe('#112233');

    $nightfall = ColorSwatch::where('code', 'nightfall')->firstOrFail();
    expect($nightfall->colors)->toBe(['#000000', '#FFFFFF']);

    // Re-running must not duplicate swatches.
    app(VendureMigrationService::class)->migrateTaxonomy('vendure_fixture');
    expect(ColorSwatch::where('code', 'teal')->count())->toBe(1);
});

it('seeds multi-tone swatches, overwrites a curated hex, and links option values', function (): void {
    $source = DB::connection('vendure_fixture');

    // Legacy group with no code but a "Color" translation: must still render as a swatch picker.
    $source->table('product_option_group')->insert(['id' => 3, 'productId' => 1, 'code' => '']);
    $source->table('product_option_group_translation')->insert(['id' => 1, 'baseId' => 3, 'languageCode' => 'en', 'name' => 'Color']);
    $source->table('product_option')->insert([
        ['id' => 5, 'groupId' => 3, 'code' => '#d9c8a8 / #b89f86'],
        ['id' => 6, 'groupId' => 3, 'code' => 'indigo'],
    ]);
    $source->table('product_option_translation')->insert([
        ['id' => 3, 'baseId' => 5, 'languageCode' => 'en', 'name' => 'Dusty Pink'],
        ['id' => 4, 'baseId' => 6, 'languageCode' => 'en', 'name' => 'Indigo'],
    ]);

    // Curated swatch that collides with a legacy label: legacy tones win.
    ColorSwatch::create(['code' => 'teal', 'name' => 'Teal', 'hex' => '#000000', 'colors' => ['#000000']]);

    $counts = app(VendureMigrationService::class)->migrate('vendure_fixture');

    expect($counts['color_swatches'])->toBeGreaterThan(0)
        ->and(ColorSwatch::where('code', 'teal')->firstOrFail()->colors)->toBe(['#112233'])
        ->and(ColorSwatch::where('code', 'dusty-pink')->firstOrFail()->colors)->toBe(['#D9C8A8', '#B89F86']);

    $group = OptionGroup::where('vendure_id', '3')->firstOrFail();
    expect($group->display_type)->toBe('color_swatch');

    $pinkValue = OptionValue::where('vendure_id', '5')->firstOrFail();
    expect($pinkValue->color_hex)->toBe('#D9C8A8')
        ->and($pinkValue->color_hexes)->toBe(['#D9C8A8', '#B89F86'])
        ->and($pinkValue->color_swatch_id)->toBe(ColorSwatch::where('code', 'dusty-pink')->value('id'));

    // Label-only legacy colours never invented a hex, and stay unlinked.
    $indigo = OptionValue::where('vendure_id', '6')->firstOrFail();
    expect($indigo->color_hex)->toBeNull()
        ->and($indigo->color_swatch_id)->toBeNull();

    // Rerun keeps one swatch per label.
    app(VendureMigrationService::class)->migrate('vendure_fixture');
    expect(ColorSwatch::where('code', 'dusty-pink')->count())->toBe(1);
});

it('writes the vendure catalog export to a csv file', function (): void {
    Storage::fake('local');

    $this->artisan('karima:export-vendure-products', [
        '--connection' => 'vendure_fixture',
        '--format' => 'csv',
        '--path' => Storage::disk('local')->path('catalog-transfers/exports/test-vendure.csv'),
    ])->assertSuccessful();

    $path = Storage::disk('local')->path('catalog-transfers/exports/test-vendure.csv');

    expect(file_exists($path))->toBeTrue();

    $handle = fopen($path, 'rb');
    $headers = fgetcsv($handle);
    $dataRows = [];
    while (($row = fgetcsv($handle)) !== false) {
        if (array_filter($row, static fn ($v): bool => $v !== null && $v !== '') !== []) {
            $dataRows[] = $row;
        }
    }
    fclose($handle);

    // CSV writer prepends a UTF-8 BOM so Excel reads the Indonesian copy correctly.
    if (is_array($headers)) {
        $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headers[0]);
    }

    expect($headers)->toBe(ProductSpreadsheetSchema::headers())
        ->and($dataRows)->toHaveCount(3)
        ->and($dataRows[0])->toHaveCount(count(ProductSpreadsheetSchema::headers()));
});

it('suffixes a legacy order code already owned by a native karima order', function (): void {
    DB::table('orders')->insert([
        'code' => 'KRM-A',
        'customer_email' => 'native@karimasyari.com',
        'customer_name' => 'Native Buyer',
        'state' => 'awaiting_payment',
        'shipping_address' => json_encode(['fullName' => 'Native Buyer']),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $service = app(VendureMigrationService::class);
    $service->migrate('vendure_fixture');
    $service->migrate('vendure_fixture');

    $legacy = Order::query()->where('vendure_id', '100')->firstOrFail();

    expect($legacy->code)->toBe('KRM-A-2')
        ->and(Order::query()->where('code', 'KRM-A')->count())->toBe(1)
        ->and(Order::query()->where('code', 'KRM-A-2')->count())->toBe(1);
});

it('skips a duplicate legacy review for the same customer and product', function (): void {
    $source = DB::connection('vendure_fixture');
    $source->table('product_review')->insert([
        ['id' => 1, 'productId' => 1, 'customerId' => 5, 'summary' => 'Bagus', 'body' => 'Bagus sekali', 'rating' => 5, 'state' => 'approved'],
        ['id' => 2, 'productId' => 1, 'customerId' => 5, 'summary' => 'Kedua', 'body' => 'Ulasan kedua', 'rating' => 4, 'state' => 'approved'],
        ['id' => 3, 'productId' => 2, 'customerId' => 5, 'summary' => 'Produk lain', 'body' => 'Beda produk', 'rating' => 4, 'state' => 'approved'],
    ]);

    $service = app(VendureMigrationService::class);
    $counts = $service->migrate('vendure_fixture');
    $service->migrate('vendure_fixture');

    expect($counts['reviews'])->toBe(2)
        ->and(ProductReview::query()->count())->toBe(2)
        ->and($service->verify('vendure_fixture')['reviews']['match'])->toBeTrue();
});

it('records one origin status history per migrated order and stays idempotent', function (): void {
    $service = app(VendureMigrationService::class);
    $service->migrate('vendure_fixture');
    $service->migrate('vendure_fixture');

    $delivered = Order::query()->where('vendure_id', '100')->firstOrFail();
    $cancelled = Order::query()->where('vendure_id', '101')->firstOrFail();

    expect($delivered->statusHistories()->count())->toBe(1)
        ->and($delivered->statusHistories()->first()?->actor_type)->toBe('system')
        ->and($delivered->statusHistories()->first()?->to_state)->toBe(OrderState::Delivered)
        ->and($cancelled->statusHistories()->count())->toBe(1)
        ->and(DB::table('carts')->where('session_id', 'vendure-102')->count())->toBe(1)
        ->and($service->verify('vendure_fixture')['order_status_histories']['match'])->toBeTrue();
});
