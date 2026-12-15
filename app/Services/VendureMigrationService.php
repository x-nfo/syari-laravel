<?php

namespace App\Services;

use App\Enums\OrderState;
use App\Enums\PromotionType;
use App\Enums\ReviewState;
use App\Enums\StockMovementType;
use App\Enums\UserRole;
use App\Models\Address;
use App\Models\Article;
use App\Models\Asset;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Collection;
use App\Models\ColorSwatch;
use App\Models\FeaturedCollection;
use App\Models\HeroBanner;
use App\Models\NewsletterSubscription;
use App\Models\OptionGroup;
use App\Models\OptionValue;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderPromotion;
use App\Models\OrderStatusHistory;
use App\Models\Page;
use App\Models\PopupBanner;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\ProductVariant;
use App\Models\PromoBanner;
use App\Models\Promotion;
use App\Models\SiteSetting;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\WishlistItem;
use App\Services\Catalog\ProductSpreadsheetSchema;
use Generator;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Schema\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use stdClass;
use Throwable;

/**
 * Idempotent ETL from the legacy Vendure PostgreSQL database into the Karima Laravel schema.
 *
 * Design rules:
 * - Every entity keeps its legacy key in the *_vendure_id columns so reruns update instead of duplicate.
 * - Soft-deleted legacy rows are preserved (deleted_at copied) so historical orders keep valid references.
 * - Content that only exists in English in the legacy DB is copied to BOTH locales (the storefront falls back
 *   to the id locale first, so leaving it empty would render blank names).
 * - Monetary values are Vendure minor units; they are divided by 100 to reach IDR.
 * - Draft carts (state = AddingItems) are migrated into `carts`/`cart_items`, not `orders`.
 */
class VendureMigrationService
{
    /** @var array<int, string> Locales the storefront expects. */
    private const LOCALES = ['id', 'en'];

    /** Products loaded per page while streaming the catalog export. */
    private const EXPORT_PAGE_SIZE = 50;

    /** @var array<string, int> vendure variant id -> laravel variant id */
    private array $variantVendureToLaravel = [];

    /** @var array<string, string> used slug -> vendure id that owns it */
    private array $usedSlugs = [];

    /** @var array<string, string> vendure product id -> final laravel slug */
    private array $productSlugs = [];

    /** @var array<string, int> color swatch slug -> laravel color_swatches id */
    private array $swatchIds = [];

    public function __construct(
        private ?InventoryService $inventoryService = null,
    ) {
        $this->inventoryService ??= app(InventoryService::class);
    }

    /**
     * Execute full idempotent migration from legacy Vendure database to Laravel tables.
     *
     * @return array<string, int>
     */
    public function migrate(string $sourceConnection = 'vendure', bool $divideMinorUnits = true): array
    {
        $source = DB::connection($sourceConnection);
        $this->assertSourceIsReachable($source);

        $counts = [];

        $assetMap = $this->migrateAssets($source, $sourceConnection);
        $counts['assets'] = count($assetMap);

        $collectionMap = $this->migrateCollections($source, $sourceConnection, $assetMap);
        $counts['collections'] = count($collectionMap);

        $productMap = $this->migrateProducts($source, $sourceConnection, $assetMap);
        $counts['products'] = count($productMap);

        $variantMap = $this->migrateVariants($source, $sourceConnection, $productMap, $assetMap, $divideMinorUnits);
        $counts['variants'] = count($variantMap);

        $this->migrateColorSwatches($source, $sourceConnection);
        $counts['color_swatches'] = count($this->swatchIds);

        $this->migrateOptionGroups($source, $sourceConnection, $productMap);
        $counts['option_groups'] = $this->countSafe($source, $sourceConnection, 'product_option_group');

        $this->migrateProductAssets($source, $sourceConnection, $productMap, $assetMap);
        $this->migrateVariantAssets($source, $sourceConnection, $variantMap, $assetMap);
        $this->migrateCollectionsPivot($source, $sourceConnection, $collectionMap, $variantMap);

        $customerToUserMap = $this->migrateCustomersAndUsers($source, $sourceConnection);
        $counts['customers'] = count($customerToUserMap);

        $facetMap = Schema::hasTable('facet_values')
            ? DB::table('facet_values')
                ->whereNotNull('vendure_id')
                ->pluck('id', 'vendure_id')
                ->map(static fn ($id): int => (int) $id)
                ->all()
            : [];

        $promotionMap = $this->migratePromotions($source, $sourceConnection, $facetMap, $variantMap, $divideMinorUnits);
        $counts['promotions'] = count($promotionMap);

        $counts['addresses'] = $this->migrateAddresses($source, $sourceConnection, $customerToUserMap);
        $counts['orders'] = $this->migrateOrders($source, $sourceConnection, $customerToUserMap, $variantMap, $assetMap, $promotionMap, $divideMinorUnits);
        $counts['carts'] = $this->migrateDraftCarts($source, $sourceConnection, $variantMap);
        $counts['articles'] = $this->migrateArticles($source, $sourceConnection);
        $counts['pages'] = $this->migratePages($source, $sourceConnection);
        $counts['banners'] = $this->migrateHomepageEntities($source, $sourceConnection, $collectionMap);
        $counts['reviews'] = $this->migrateReviews($source, $sourceConnection, $productMap, $customerToUserMap);
        $counts['wishlist'] = $this->migrateWishlist($source, $sourceConnection, $customerToUserMap, $variantMap);
        $counts['newsletter'] = $this->migrateNewsletter($source, $sourceConnection);

        return $counts;
    }

    /**
     * Compare source Vendure totals against target Laravel totals for integrity verification.
     *
     * @return array<string, array{source: int, target: int, match: bool}>
     */
    public function verify(string $sourceConnection = 'vendure', bool $divideMinorUnits = true): array
    {
        $source = DB::connection($sourceConnection);
        $schema = Schema::connection($sourceConnection);
        $checks = [];

        $live = fn (string $table): int => $schema->hasTable($table)
            ? ($schema->hasColumn($table, 'deletedAt')
                ? $source->table($table)->whereNull('deletedAt')->count()
                : $source->table($table)->count())
            : 0;

        $pairs = [
            'assets' => ['source' => fn () => $live('asset'), 'target' => Asset::query()->whereNotNull('vendure_id')->count()],
            'collections' => ['source' => fn () => $this->countMigratableCollections($source, $schema), 'target' => Collection::query()->whereNotNull('vendure_id')->count()],
            'products' => [
                'source' => fn () => $schema->hasTable('product') ? $source->table('product')->count() : 0,
                'target' => Product::withTrashed()->whereNotNull('vendure_id')->count(),
            ],
            'variants' => [
                'source' => fn () => $schema->hasTable('product_variant') ? $source->table('product_variant')->count() : 0,
                'target' => ProductVariant::withTrashed()->whereNotNull('vendure_id')->count(),
            ],
            'customers' => ['source' => fn () => $live('customer'), 'target' => User::query()->whereNotNull('vendure_customer_id')->count()],
            'addresses' => [
                'source' => fn () => $this->countMigratableAddresses($source, $schema),
                'target' => Address::query()
                    ->select(['user_id', 'street_line1', 'postal_code'])
                    ->distinct()
                    ->count('user_id'),
            ],
            'articles' => ['source' => fn () => $live('article'), 'target' => Article::query()->whereNotNull('vendure_id')->count()],
            'pages' => ['source' => fn () => $live('page'), 'target' => Page::query()->whereNotNull('vendure_id')->count()],
            'reviews' => ['source' => fn () => $this->countMigratableReviews($source, $schema), 'target' => ProductReview::query()->whereNotNull('vendure_id')->count()],
            'newsletter' => ['source' => fn () => $live('newsletter_subscription'), 'target' => NewsletterSubscription::query()->count()],
        ];

        foreach ($pairs as $key => $cfg) {
            $sourceCount = (int) $cfg['source']();
            $targetCount = (int) $cfg['target'];

            $checks[$key] = [
                'source' => $sourceCount,
                'target' => $targetCount,
                'match' => $sourceCount === $targetCount,
            ];
        }

        // Placed orders count & revenue parity (excluding draft AddingItems carts)
        $sourceOrders = 0;
        $sourceRevenue = 0;
        if ($schema->hasTable('order')) {
            $placedQuery = $source->table('order')->where('state', '!=', 'AddingItems');
            $sourceOrders = $placedQuery->count();

            $rows = $source->table('order')
                ->where('state', '!=', 'AddingItems')
                ->select(['subTotalWithTax', 'shippingWithTax'])
                ->get();

            foreach ($rows as $row) {
                $raw = ((int) ($row->subTotalWithTax ?? 0)) + ((int) ($row->shippingWithTax ?? 0));
                $sourceRevenue += $this->toIdr($raw, $divideMinorUnits);
            }
        }

        $targetOrders = Order::query()->whereNotNull('vendure_id')->count();
        $targetRevenue = (int) Order::query()->whereNotNull('vendure_id')->sum('grand_total');

        $checks['orders'] = [
            'source' => $sourceOrders,
            'target' => $targetOrders,
            'match' => $sourceOrders === $targetOrders,
        ];
        $checks['orders_revenue_idr'] = [
            'source' => $sourceRevenue,
            'target' => $targetRevenue,
            'match' => $sourceRevenue === $targetRevenue,
        ];

        // Order-line parity: every placed Vendure order line must exist as a migrated order item.
        $sourceOrderLines = $schema->hasTable('order_line')
            ? $source->table('order_line')->whereIn('orderId', $source->table('order')->where('state', '!=', 'AddingItems')->select('id'))
                ->count()
            : 0;
        $targetOrderItems = OrderItem::query()
            ->whereIn('order_id', Order::query()->whereNotNull('vendure_id')->select('id'))
            ->count();
        $checks['order_items'] = [
            'source' => $sourceOrderLines,
            'target' => $targetOrderItems,
            'match' => $sourceOrderLines === $targetOrderItems,
        ];

        // Every migrated order must carry at least one status-history row (the imported origin entry).
        $migratedOrderIds = Order::query()->whereNotNull('vendure_id')->pluck('id');
        $ordersWithHistory = OrderStatusHistory::query()
            ->whereIn('order_id', $migratedOrderIds)
            ->distinct()
            ->count('order_id');
        $checks['order_status_histories'] = [
            'source' => $migratedOrderIds->count(),
            'target' => $ordersWithHistory,
            'match' => $migratedOrderIds->count() === $ordersWithHistory,
        ];

        $sourcePromotions = $schema->hasTable('promotion') ? $source->table('promotion')->count() : 0;
        $targetPromotions = Promotion::query()->whereNotNull('vendure_id')->count();
        $checks['promotions'] = [
            'source' => $sourcePromotions,
            'target' => $targetPromotions,
            'match' => $sourcePromotions === $targetPromotions,
        ];

        $variantsExpectingInitial = ProductVariant::query()
            ->whereNotNull('vendure_id')
            ->where('track_inventory', true)
            ->where('stock_on_hand', '>', 0)
            ->pluck('id');
        $variantsWithMovement = StockMovement::query()
            ->whereIn('product_variant_id', $variantsExpectingInitial)
            ->distinct()
            ->count('product_variant_id');
        $checks['stock_movements'] = [
            'source' => $variantsExpectingInitial->count(),
            'target' => $variantsWithMovement,
            'match' => $variantsExpectingInitial->count() === $variantsWithMovement,
        ];

        $migratedProductIds = Product::withTrashed()->whereNotNull('vendure_id')->pluck('id');
        $sourceProductAssets = $schema->hasTable('product_asset') ? $source->table('product_asset')->count() : 0;
        $targetProductAssets = DB::table('product_assets')->whereIn('product_id', $migratedProductIds)->count();
        $checks['product_assets'] = [
            'source' => $sourceProductAssets,
            'target' => $targetProductAssets,
            'match' => $sourceProductAssets === $targetProductAssets,
        ];

        $sourceVariantAssets = $schema->hasTable('product_variant_asset') ? $source->table('product_variant_asset')->count() : 0;
        $migratedVariantIdsForAssets = ProductVariant::withTrashed()->whereNotNull('vendure_id')->pluck('id');
        $targetVariantAssets = Schema::hasTable('product_variant_assets')
            ? DB::table('product_variant_assets')->whereIn('product_variant_id', $migratedVariantIdsForAssets)->count()
            : 0;
        $checks['product_variant_assets'] = [
            'source' => $sourceVariantAssets,
            'target' => $targetVariantAssets,
            'match' => $sourceVariantAssets === $targetVariantAssets,
        ];

        $sourceOptionGroups = $schema->hasTable('product_option_group')
            ? $source->table('product_option_group')->whereNotNull('productId')->count()
            : 0;
        $targetOptionGroups = OptionGroup::query()->whereNotNull('vendure_id')->count();
        $checks['option_groups'] = [
            'source' => $sourceOptionGroups,
            'target' => $targetOptionGroups,
            'match' => $sourceOptionGroups === $targetOptionGroups,
        ];

        $sourceOptionValues = 0;
        if ($schema->hasTable('product_option') && $schema->hasTable('product_option_group')) {
            $validGroupIds = $source->table('product_option_group')->whereNotNull('productId')->pluck('id');
            $sourceOptionValues = $source->table('product_option')->whereIn('groupId', $validGroupIds)->count();
        }
        $targetOptionValues = OptionValue::query()->whereNotNull('vendure_id')->count();
        $checks['option_values'] = [
            'source' => $sourceOptionValues,
            'target' => $targetOptionValues,
            'match' => $sourceOptionValues === $targetOptionValues,
        ];

        $sourceVariantOptions = $schema->hasTable('product_variant_options_product_option')
            ? $source->table('product_variant_options_product_option')->count()
            : 0;
        $migratedVariantIds = ProductVariant::withTrashed()->whereNotNull('vendure_id')->pluck('id');
        $targetVariantOptions = DB::table('option_value_product_variant')
            ->whereIn('product_variant_id', $migratedVariantIds)
            ->count();
        $checks['variant_options'] = [
            'source' => $sourceVariantOptions,
            'target' => $targetVariantOptions,
            'match' => $sourceVariantOptions === $targetVariantOptions,
        ];

        return $checks;
    }

    private function assertSourceIsReachable(ConnectionInterface $source): void
    {
        $source->table('product')->limit(1)->get();
    }

    private function countSafe(ConnectionInterface $source, string $conn, string $table): int
    {
        return Schema::connection($conn)->hasTable($table) ? $source->table($table)->count() : 0;
    }

    /**
     * @return array<string, int> Map of vendure asset ID -> Laravel asset ID
     */
    private function migrateAssets(ConnectionInterface $source, string $conn): array
    {
        if (! Schema::connection($conn)->hasTable('asset')) {
            return [];
        }

        $map = [];
        $hasAltText = Schema::hasColumn('assets', 'alt_text');

        foreach ($source->table('asset')->get() as $row) {
            $vid = (string) $row->id;
            $name = (string) ($row->name ?? 'asset-'.$vid);
            $attributes = [
                'name' => $name,
                'disk' => 'r2',
                'source_path' => (string) ($row->source ?? ''),
                'preview_path' => isset($row->preview) && (string) $row->preview !== '' ? (string) $row->preview : null,
                'mime_type' => isset($row->mimeType) ? (string) $row->mimeType : null,
                'width' => isset($row->width) ? (int) $row->width : null,
                'height' => isset($row->height) ? (int) $row->height : null,
                'file_size' => (int) ($row->fileSize ?? 0),
            ];

            // Vendure has no alt text: the asset name is the only human label available, so seed the
            // translatable alt_text from it to keep the media library accessible.
            if ($hasAltText) {
                $attributes['alt_text'] = $this->localisedLabel([], $name);
            }

            $asset = Asset::query()->updateOrCreate(['vendure_id' => $vid], $attributes);
            $map[$vid] = $asset->id;
        }

        return $map;
    }

    /**
     * @param  array<string, int>  $assetMap
     * @return array<string, int>
     */
    private function migrateCollections(ConnectionInterface $source, string $conn, array $assetMap): array
    {
        if (! Schema::connection($conn)->hasTable('collection')) {
            return [];
        }

        $translations = $this->loadTranslations($source, $conn, 'collection_translation');
        $map = [];
        $parentLinks = [];

        foreach ($source->table('collection')->orderBy('id')->get() as $row) {
            $vid = (string) $row->id;
            $trans = $translations[$vid] ?? [];
            $slug = $this->firstFilled($trans['slug'] ?? []) ?? "collection-{$vid}";

            // Skip Vendure internal root collection
            if ($slug === '__root_collection__') {
                continue;
            }

            $slug = $this->uniqueSlug($slug, $vid, 'collection');
            $name = $this->localisedName($trans['name'] ?? [], $slug);
            $description = $this->localisedDescription($trans['description'] ?? []);

            $collection = Collection::query()->updateOrCreate(
                ['vendure_id' => $vid],
                [
                    'slug' => $slug,
                    'name' => $name,
                    'description' => $description,
                    'featured_asset_id' => isset($row->featuredAssetId) ? ($assetMap[(string) $row->featuredAssetId] ?? null) : null,
                    'sort_order' => (int) ($row->position ?? 0),
                    'is_active' => ! (bool) ($row->isPrivate ?? false),
                ],
            );

            $map[$vid] = $collection->id;
            if (isset($row->parentId)) {
                $parentLinks[$vid] = (string) $row->parentId;
            }
        }

        foreach ($parentLinks as $childVid => $parentVid) {
            if (isset($map[$childVid], $map[$parentVid])) {
                Collection::query()->whereKey($map[$childVid])->update(['parent_id' => $map[$parentVid]]);
            }
        }

        return $map;
    }

    /**
     * @param  array<string, int>  $assetMap
     * @return array<string, int>
     */
    private function migrateProducts(ConnectionInterface $source, string $conn, array $assetMap): array
    {
        $schema = Schema::connection($conn);
        if (! $schema->hasTable('product')) {
            return [];
        }

        $translations = $this->loadTranslations($source, $conn, 'product_translation');

        // Live products claim their original slug first; trashed products receive the numbered suffix.
        $rows = $source->table('product')->get()
            ->sortBy(static fn ($row): array => [$row->deletedAt === null ? 0 : 1, (int) $row->id])
            ->values();

        $map = [];
        $hasImageAsset = Schema::hasColumn('products', 'image_asset_id');

        foreach ($rows as $row) {
            $vid = (string) $row->id;
            $trans = $translations[$vid] ?? [];
            $slug = $this->uniqueSlug($this->firstFilled($trans['slug'] ?? []) ?? "product-{$vid}", $vid, 'product');
            $name = $this->localisedName($trans['name'] ?? [], $slug);
            $description = $this->localisedDescription($trans['description'] ?? []);
            $featuredAssetId = isset($row->featuredAssetId) ? ($assetMap[(string) $row->featuredAssetId] ?? null) : null;

            $attributes = [
                'slug' => $slug,
                'name' => $name,
                'description' => $description,
                'featured_asset_id' => $featuredAssetId,
                'weight' => (int) ($row->customFieldsWeight ?? 0),
                'length' => isset($row->customFieldsLength) ? (int) $row->customFieldsLength : null,
                'width' => isset($row->customFieldsWidth) ? (int) $row->customFieldsWidth : null,
                'height' => isset($row->customFieldsHeight) ? (int) $row->customFieldsHeight : null,
                'is_enabled' => (bool) ($row->enabled ?? true),
            ];

            // Media Library link added after the first ETL: keep it in sync with the legacy featured asset.
            if ($hasImageAsset) {
                $attributes['image_asset_id'] = $featuredAssetId;
            }

            $product = Product::withTrashed()->updateOrCreate(['vendure_id' => $vid], $attributes);
            $product->forceFill(['deleted_at' => $row->deletedAt ?? null])->saveQuietly();
            $map[$vid] = $product->id;
            $this->productSlugs[$vid] = $slug;
        }

        return $map;
    }

    /**
     * Vendure "options" (color/size) are migrated into option_groups/option_values so the storefront variant
     * selector can show colours and sizes instead of a bare SKU list.
     *
     * @param  array<string, int>  $productMap
     */
    private function migrateOptionGroups(ConnectionInterface $source, string $conn, array $productMap): void
    {
        $schema = Schema::connection($conn);
        if (! $schema->hasTable('product_option_group') || ! $schema->hasTable('product_option')) {
            return;
        }

        $groupTranslations = $this->loadTranslations($source, $conn, 'product_option_group_translation');
        $valueTranslations = $this->loadTranslations($source, $conn, 'product_option_translation');

        $groupMap = [];

        foreach ($source->table('product_option_group')->orderBy('id')->get() as $row) {
            $productId = $productMap[(string) ($row->productId ?? '')] ?? null;
            if ($productId === null) {
                continue;
            }

            $vid = (string) $row->id;
            $trans = $groupTranslations[$vid] ?? [];
            $code = (string) ($row->code ?? 'option');
            $label = $this->optionGroupLabel($code);
            $name = $this->localisedLabel($trans['name'] ?? [], $label);

            $group = OptionGroup::query()->updateOrCreate(
                ['vendure_id' => $vid],
                [
                    'product_id' => $productId,
                    'code' => $code,
                    'name' => $name,
                    'display_type' => $this->isColorDimension($code, $this->firstFilled($trans['name'] ?? []) ?? $label) ? 'color_swatch' : 'pill',
                ],
            );
            $groupMap[$vid] = $group->id;
        }

        $valueMap = [];
        $groupSwatchValues = [];
        foreach ($source->table('product_option')->orderBy('id')->get() as $row) {
            $groupId = $groupMap[(string) ($row->groupId ?? '')] ?? null;
            if ($groupId === null) {
                continue;
            }

            $vid = (string) $row->id;
            $trans = $valueTranslations[$vid] ?? [];
            $code = (string) ($row->code ?? "opt-{$vid}");
            $label = $this->optionValueLabel($code);
            $hexes = $this->hexesFromCode($code);
            $swatch = $this->optionSwatchKey($trans, $code);
            $swatchId = $swatch !== null ? ($this->swatchIds[$swatch['slug']] ?? null) : null;

            if ($swatchId !== null && isset($groupSwatchValues[$groupId][$swatchId])) {
                $valueMap[$vid] = $groupSwatchValues[$groupId][$swatchId];

                continue;
            }

            if ($swatchId !== null) {
                $existingBySwatch = OptionValue::query()
                    ->where('option_group_id', $groupId)
                    ->where('color_swatch_id', $swatchId)
                    ->orderBy('id')
                    ->first();

                if ($existingBySwatch !== null && (string) $existingBySwatch->vendure_id !== $vid) {
                    $groupSwatchValues[$groupId][$swatchId] = $existingBySwatch->id;
                    $valueMap[$vid] = $existingBySwatch->id;

                    continue;
                }
            }

            if ($hexes === [] && $swatchId !== null) {
                $swatchColors = ColorSwatch::query()->find($swatchId)?->resolvedColors() ?? [];
                $hexes = $swatchColors;
            }

            $value = OptionValue::query()->updateOrCreate(
                ['vendure_id' => $vid],
                [
                    'option_group_id' => $groupId,
                    'code' => $code,
                    'name' => $this->localisedLabel($trans['name'] ?? [], $label),
                    'color_hex' => $hexes[0] ?? null,
                    'color_hexes' => $hexes !== [] ? $hexes : null,
                    'color_swatch_id' => $swatchId,
                ],
            );
            $valueMap[$vid] = $value->id;
            if ($swatchId !== null) {
                $groupSwatchValues[$groupId][$swatchId] = $value->id;
            }
        }

        if ($schema->hasTable('product_variant_options_product_option')) {
            foreach ($source->table('product_variant_options_product_option')->get() as $pivot) {
                $optionValueId = $valueMap[(string) ($pivot->productOptionId ?? '')] ?? null;
                $variantVid = (string) ($pivot->productVariantId ?? '');
                $variantLaravelId = $this->variantVendureToLaravel[$variantVid] ?? $this->variantLaravelIdByVendure($variantVid);
                if ($optionValueId !== null && $variantLaravelId !== null) {
                    DB::table('option_value_product_variant')->insertOrIgnore([
                        'option_value_id' => $optionValueId,
                        'product_variant_id' => $variantLaravelId,
                    ]);
                }
            }
        }
    }

    /**
     * @param  array<string, int>  $productMap
     * @param  array<string, int>  $assetMap
     * @return array<string, int>
     */
    private function migrateVariants(
        ConnectionInterface $source,
        string $conn,
        array $productMap,
        array $assetMap,
        bool $divideMinorUnits,
    ): array {
        $schema = Schema::connection($conn);
        if (! $schema->hasTable('product_variant')) {
            return [];
        }

        $translations = $this->loadTranslations($source, $conn, 'product_variant_translation');

        $prices = [];
        if ($schema->hasTable('product_variant_price')) {
            foreach ($source->table('product_variant_price')->get() as $priceRow) {
                $prices[(string) $priceRow->variantId] = (int) ($priceRow->price ?? 0);
            }
        }

        $stocks = [];
        if ($schema->hasTable('stock_level')) {
            foreach ($source->table('stock_level')->get() as $stockRow) {
                $vid = (string) $stockRow->productVariantId;
                $stocks[$vid] = ($stocks[$vid] ?? 0) + (int) ($stockRow->stockOnHand ?? 0);
            }
        }

        $skuParts = $this->variantSkuParts($source, $conn);

        $map = [];
        $usedSkus = [];
        $hasImageAsset = Schema::hasColumn('product_variants', 'image_asset_id');

        foreach ($source->table('product_variant')->orderBy('id')->get() as $row) {
            $vid = (string) $row->id;
            $productVendureId = (string) ($row->productId ?? '');
            $productId = $productMap[$productVendureId] ?? null;
            if ($productId === null) {
                continue;
            }

            $trans = $translations[$vid] ?? [];
            $sku = $this->uniqueSku(
                $this->buildVariantSku($this->productSlugs[$productVendureId] ?? '', $skuParts[$vid] ?? []),
                $vid,
                $usedSkus,
            );

            $rawPrice = $prices[$vid] ?? 0;
            $featuredAssetId = isset($row->featuredAssetId) ? ($assetMap[(string) $row->featuredAssetId] ?? null) : null;

            $attributes = [
                'product_id' => $productId,
                'sku' => $sku,
                'name' => $this->localisedVariantName($trans['name'] ?? [], $sku),
                'price' => $this->toIdr($rawPrice, $divideMinorUnits),
                'stock_on_hand' => $stocks[$vid] ?? 0,
                'track_inventory' => strtoupper((string) ($row->trackInventory ?? 'TRUE')) !== 'FALSE',
                'weight' => (int) ($row->customFieldsWeight ?? 0),
                'length' => isset($row->customFieldsLength) ? (int) $row->customFieldsLength : null,
                'width' => isset($row->customFieldsWidth) ? (int) $row->customFieldsWidth : null,
                'height' => isset($row->customFieldsHeight) ? (int) $row->customFieldsHeight : null,
                'featured_asset_id' => $featuredAssetId,
                'is_enabled' => (bool) ($row->enabled ?? true),
            ];

            if ($hasImageAsset) {
                $attributes['image_asset_id'] = $featuredAssetId;
            }

            $variant = ProductVariant::withTrashed()->updateOrCreate(['vendure_id' => $vid], $attributes);
            $variant->forceFill(['deleted_at' => $row->deletedAt ?? null])->saveQuietly();
            $map[$vid] = $variant->id;

            $this->recordOpeningStock($variant, (int) ($stocks[$vid] ?? 0));
        }

        $this->variantVendureToLaravel = $map;

        return $map;
    }

    private function recordOpeningStock(ProductVariant $variant, int $quantity): void
    {
        if ($quantity <= 0 || ! $variant->track_inventory) {
            return;
        }

        $alreadyRecorded = StockMovement::query()
            ->where('product_variant_id', $variant->id)
            ->where('type', StockMovementType::Initial)
            ->exists();

        if ($alreadyRecorded) {
            return;
        }

        $this->inventoryService?->recordInitial($variant, $quantity);
    }

    private function variantLaravelIdByVendure(string $vendureVariantId): ?int
    {
        if ($this->variantVendureToLaravel === []) {
            foreach (ProductVariant::withTrashed()->whereNotNull('vendure_id')->get(['id', 'vendure_id']) as $v) {
                $this->variantVendureToLaravel[(string) $v->vendure_id] = $v->id;
            }
        }

        return $this->variantVendureToLaravel[$vendureVariantId] ?? null;
    }

    /**
     * @param  array<string, int>  $productMap
     * @param  array<string, int>  $assetMap
     */
    private function migrateProductAssets(ConnectionInterface $source, string $conn, array $productMap, array $assetMap): void
    {
        if (! Schema::connection($conn)->hasTable('product_asset')) {
            return;
        }

        /** @var array<int, list<int>> $expectedByProduct */
        $expectedByProduct = [];

        foreach ($source->table('product_asset')->orderBy('position')->get() as $row) {
            $pid = $productMap[(string) ($row->productId ?? '')] ?? null;
            $assetId = $assetMap[(string) ($row->assetId ?? '')] ?? null;
            if ($pid === null || $assetId === null) {
                continue;
            }

            $expectedByProduct[$pid][] = $assetId;

            DB::table('product_assets')->updateOrInsert(
                [
                    'product_id' => $pid,
                    'asset_id' => $assetId,
                ],
                [
                    'sort_order' => (int) ($row->position ?? 0),
                ],
            );
        }

        foreach ($expectedByProduct as $pid => $assetIds) {
            DB::table('product_assets')
                ->where('product_id', $pid)
                ->whereNotIn('asset_id', $assetIds)
                ->delete();
        }
    }

    /**
     * @param  array<string, int>  $variantMap
     * @param  array<string, int>  $assetMap
     */
    private function migrateVariantAssets(ConnectionInterface $source, string $conn, array $variantMap, array $assetMap): void
    {
        if (! Schema::connection($conn)->hasTable('product_variant_asset') || ! Schema::hasTable('product_variant_assets')) {
            return;
        }

        /** @var array<int, list<int>> $expectedByVariant */
        $expectedByVariant = [];

        foreach ($source->table('product_variant_asset')->orderBy('position')->get() as $row) {
            $vid = $variantMap[(string) ($row->productVariantId ?? '')] ?? null;
            $assetId = $assetMap[(string) ($row->assetId ?? '')] ?? null;
            if ($vid === null || $assetId === null) {
                continue;
            }

            $expectedByVariant[$vid][] = $assetId;

            DB::table('product_variant_assets')->updateOrInsert(
                [
                    'product_variant_id' => $vid,
                    'asset_id' => $assetId,
                ],
                [
                    'sort_order' => (int) ($row->position ?? 0),
                ],
            );
        }

        foreach ($expectedByVariant as $vid => $assetIds) {
            DB::table('product_variant_assets')
                ->where('product_variant_id', $vid)
                ->whereNotIn('asset_id', $assetIds)
                ->delete();
        }
    }

    /**
     * @param  array<string, int>  $collectionMap
     * @param  array<string, int>  $variantMap
     */
    private function migrateCollectionsPivot(ConnectionInterface $source, string $conn, array $collectionMap, array $variantMap): void
    {
        if (! Schema::connection($conn)->hasTable('collection_product_variants_product_variant')) {
            return;
        }

        $variantToProduct = ProductVariant::withTrashed()->pluck('product_id', 'id')->all();
        $position = 0;

        foreach ($source->table('collection_product_variants_product_variant')->get() as $pivot) {
            $cid = $collectionMap[(string) ($pivot->collectionId ?? '')] ?? null;
            $variantId = $variantMap[(string) ($pivot->productVariantId ?? '')] ?? null;
            $pid = $variantId !== null ? ($variantToProduct[$variantId] ?? null) : null;

            if ($cid !== null && $pid !== null) {
                DB::table('collection_product')->insertOrIgnore([
                    'collection_id' => $cid,
                    'product_id' => $pid,
                    'sort_order' => $position++,
                ]);
            }
        }
    }

    /**
     * Migrate Vendure customers & users, preserving original bcrypt password hashes.
     *
     * @return array<string, int> Map of vendure customer ID -> Laravel User ID
     */
    private function migrateCustomersAndUsers(ConnectionInterface $source, string $conn): array
    {
        $schema = Schema::connection($conn);
        if (! $schema->hasTable('customer')) {
            return [];
        }

        $authHashes = [];
        if ($schema->hasTable('authentication_method')) {
            foreach ($source->table('authentication_method')->get() as $auth) {
                if (isset($auth->userId, $auth->passwordHash) && (string) $auth->passwordHash !== '') {
                    $authHashes[(string) $auth->userId] = (string) $auth->passwordHash;
                }
            }
        }

        $verifiedUsers = [];
        if ($schema->hasTable('user')) {
            foreach ($source->table('user')->get() as $u) {
                $verifiedUsers[(string) $u->id] = (bool) ($u->verified ?? false);
            }
        }

        // Vendure admins (super-admin/administrator roles) keep their elevated role; storefront
        // customers stay regular customers. Guarded by table presence so a sharded dump with no
        // RBAC tables simply maps everyone to Customer as before.
        $adminUserIds = $this->vendureAdminUserIds($source, $schema);

        $map = [];
        $skipEmails = [];

        foreach ($source->table('customer')->orderBy('id')->get() as $row) {
            $cid = (string) $row->id;
            $email = strtolower(trim((string) ($row->emailAddress ?? '')));
            if ($email === '') {
                continue;
            }

            // Soft-deleted legacy customers cannot own rows (orders/addresses); skip them entirely.
            if (($row->deletedAt ?? null) !== null) {
                $skipEmails[$email] = true;

                continue;
            }

            $firstName = trim((string) ($row->firstName ?? ''));
            $lastName = trim((string) ($row->lastName ?? ''));
            $fullName = trim("{$firstName} {$lastName}") ?: $email;
            $vendureUserId = isset($row->userId) ? (string) $row->userId : null;
            $bcryptHash = $vendureUserId !== null ? ($authHashes[$vendureUserId] ?? null) : null;

            $user = User::query()->where('vendure_customer_id', $cid)
                ->orWhere('email', $email)
                ->first();

            if ($user === null) {
                $user = new User;
                $user->email = $email;
                $user->role = in_array((string) $vendureUserId, $adminUserIds, true) ? UserRole::Admin : UserRole::Customer;
            }

            $user->name = $fullName;
            $user->first_name = $firstName !== '' ? $firstName : null;
            $user->last_name = $lastName !== '' ? $lastName : null;
            $user->phone = isset($row->phoneNumber) && (string) $row->phoneNumber !== '' ? (string) $row->phoneNumber : null;
            $user->rajaongkir_destination_id = isset($row->customFieldsRajaongkirdestinationid) && (string) $row->customFieldsRajaongkirdestinationid !== ''
                ? (string) $row->customFieldsRajaongkirdestinationid
                : null;
            $user->vendure_customer_id = $cid;
            $user->vendure_user_id = $vendureUserId;
            $user->has_password = $bcryptHash !== null;
            // Never reset an already-verified address on rerun: a verification that happened in Laravel
            // after the first migration takes precedence over a stale legacy `verified=false`.
            $user->email_verified_at = ($vendureUserId !== null && ($verifiedUsers[$vendureUserId] ?? false))
                ? ($user->email_verified_at ?? now())
                : ($user->email_verified_at ?? null);

            if (! $user->exists) {
                $user->password = Str::password(32);
            }

            $user->save();

            if ($bcryptHash !== null) {
                // Normalize Node.js bcryptjs prefixes ($2a$, $2b$) to PHP $2y$ without regex backreference expansion
                $normalizedHash = (str_starts_with($bcryptHash, '$2a$') || str_starts_with($bcryptHash, '$2b$'))
                    ? '$2y$'.substr($bcryptHash, 4)
                    : $bcryptHash;
                DB::table('users')->where('id', $user->id)->update(['password' => $normalizedHash]);
            }

            $map[$cid] = $user->id;
        }

        if ($skipEmails !== []) {
            Log::info('Vendure ETL: soft-deleted customers skipped.', ['emails' => array_keys($skipEmails)]);
        }

        return $map;
    }

    /**
     * @param  array<string, int>  $customerToUserMap
     */
    private function migrateAddresses(ConnectionInterface $source, string $conn, array $customerToUserMap): int
    {
        if (! Schema::connection($conn)->hasTable('address')) {
            return 0;
        }

        $count = 0;
        foreach ($source->table('address')->get() as $row) {
            $userId = $customerToUserMap[(string) ($row->customerId ?? '')] ?? null;
            if ($userId === null) {
                continue;
            }

            Address::query()->updateOrCreate(
                [
                    'user_id' => $userId,
                    'street_line1' => (string) ($row->streetLine1 ?? ''),
                    'postal_code' => isset($row->postalCode) ? (string) $row->postalCode : null,
                ],
                [
                    'full_name' => (string) ($row->fullName ?? 'Pelanggan'),
                    'phone' => isset($row->phoneNumber) ? (string) $row->phoneNumber : null,
                    'street_line2' => isset($row->streetLine2) ? (string) $row->streetLine2 : null,
                    'city' => (string) ($row->city ?? ''),
                    'province' => isset($row->province) ? (string) $row->province : null,
                    'country_code' => 'ID',
                    'rajaongkir_destination_id' => isset($row->customFieldsRajaongkirdestinationid)
                        ? (string) $row->customFieldsRajaongkirdestinationid
                        : null,
                    'is_default_shipping' => (bool) ($row->defaultShippingAddress ?? false),
                    'is_default_billing' => (bool) ($row->defaultBillingAddress ?? false),
                ],
            );
            $count++;
        }

        return $count;
    }

    /**
     * @param  array<string, int>  $customerToUserMap
     * @param  array<string, int>  $variantMap
     * @param  array<string, int>  $assetMap
     * @param  array<string, int>  $promotionMap
     */
    private function migrateOrders(
        ConnectionInterface $source,
        string $conn,
        array $customerToUserMap,
        array $variantMap,
        array $assetMap,
        array $promotionMap,
        bool $divideMinorUnits,
    ): int {
        $schema = Schema::connection($conn);
        if (! $schema->hasTable('order')) {
            return 0;
        }

        $count = 0;
        $orders = $source->table('order')
            ->where('state', '!=', 'AddingItems')
            ->orderBy('id')
            ->get();

        $orderLines = [];
        if ($schema->hasTable('order_line')) {
            foreach ($source->table('order_line')->get() as $line) {
                $orderLines[(string) $line->orderId][] = $line;
            }
        }

        $orderPromotions = [];
        if ($schema->hasTable('order_promotions_promotion')) {
            foreach ($source->table('order_promotions_promotion')->get() as $pivot) {
                $orderPromotions[(string) $pivot->orderId][] = (string) $pivot->promotionId;
            }
        }

        $orderSurcharges = [];
        if ($schema->hasTable('surcharge')) {
            foreach ($source->table('surcharge')->get() as $surcharge) {
                if ($surcharge->orderId !== null) {
                    $orderSurcharges[(string) $surcharge->orderId][] = $surcharge;
                }
            }
        }

        foreach ($orders as $row) {
            $vid = (string) $row->id;
            $code = (string) ($row->code ?? "KRM-LEGACY-{$vid}");
            // `orders.code` is globally unique: when a native (non-migrated) order already owns it,
            // suffix the legacy code instead of letting updateOrCreate violate the constraint.
            $code = $this->resolveOrderCode($code, $vid);
            $userId = isset($row->customerId) ? ($customerToUserMap[(string) $row->customerId] ?? null) : null;
            $user = $userId !== null ? User::query()->find($userId) : null;

            $shippingAddr = is_string($row->shippingAddress ?? null)
                ? (json_decode($row->shippingAddress, true) ?: [])
                : (is_array($row->shippingAddress ?? null) ? $row->shippingAddress : []);

            $netSubtotal = $this->toIdr((int) ($row->subTotalWithTax ?? 0), $divideMinorUnits);
            $shipping = $this->toIdr((int) ($row->shippingWithTax ?? 0), $divideMinorUnits);
            $grandTotal = $netSubtotal + $shipping;

            $linesForOrder = $orderLines[$vid] ?? [];
            $grossLinesIdr = 0;
            $lineDiscountsIdr = 0;
            $lineDiscountById = [];
            $adjustmentPromotions = [];
            foreach ($linesForOrder as $line) {
                $qty = max(1, (int) ($line->quantity ?? 1));
                $unitPrice = $this->toIdr((int) ($line->listPrice ?? 0), $divideMinorUnits);
                $grossLinesIdr += $unitPrice * $qty;
                $parsedAdj = $this->extractLineAdjustments($line->adjustments ?? null, $divideMinorUnits);
                $lineDiscount = $parsedAdj['discount_amount'];
                $lineDiscountsIdr += $lineDiscount;
                $lineDiscountById[(string) ($line->id ?? spl_object_id($line))] = $lineDiscount;
                foreach ($parsedAdj['promotions'] as $promoKey => $promoData) {
                    if (! isset($adjustmentPromotions[$promoKey])) {
                        $adjustmentPromotions[$promoKey] = $promoData;
                    } else {
                        $adjustmentPromotions[$promoKey]['discount_amount'] += $promoData['discount_amount'];
                    }
                }
            }

            $surchargeDiscountIdr = 0;
            foreach ($orderSurcharges[$vid] ?? [] as $surcharge) {
                $listPrice = (int) ($surcharge->listPrice ?? 0);
                if ($listPrice < 0) {
                    $surchargeDiscountIdr += $this->toIdr(abs($listPrice), $divideMinorUnits);
                }
            }

            $discountTotal = max($lineDiscountsIdr + $surchargeDiscountIdr, max(0, $grossLinesIdr - $netSubtotal));
            $subtotal = $netSubtotal + $discountTotal;

            $linkedPromotionIds = [];
            foreach ($orderPromotions[$vid] ?? [] as $promoVid) {
                if (isset($promotionMap[$promoVid])) {
                    $linkedPromotionIds[] = $promotionMap[$promoVid];
                }
            }
            $couponCode = $this->firstCouponCode($row->couponCodes ?? null);
            $primaryPromotionId = $linkedPromotionIds[0] ?? null;
            $state = $this->mapOrderState((string) ($row->state ?? 'ArrangingPayment'));
            $placedAt = $row->orderPlacedAt ?? $row->createdAt ?? now();

            $receiptPath = null;
            if (isset($row->customFieldsPaymentreceiptid)) {
                $assetId = $assetMap[(string) $row->customFieldsPaymentreceiptid] ?? null;
                $receiptPath = $assetId !== null ? Asset::query()->whereKey($assetId)->value('source_path') : null;
            }

            $resolvedName = $user !== null
                ? $user->name
                : (string) ($shippingAddr['fullName'] ?? 'Pelanggan');
            $resolvedPhone = $user !== null && $user->phone !== null
                ? $user->phone
                : ($shippingAddr['phoneNumber'] ?? null);

            $order = Order::query()->updateOrCreate(
                ['vendure_id' => $vid],
                [
                    'code' => $code,
                    'user_id' => $userId,
                    'customer_email' => $user !== null ? $user->email : Order::LEGACY_PLACEHOLDER_EMAIL,
                    'customer_name' => $resolvedName !== '' ? $resolvedName : 'Pelanggan',
                    'customer_phone' => is_string($resolvedPhone) && $resolvedPhone !== '' ? $resolvedPhone : null,
                    'state' => $state,
                    'shipping_address' => $shippingAddr,
                    'shipping_courier' => $this->firstShippingLineCourier($row, $source, $schema),
                    'subtotal' => $subtotal,
                    'discount_total' => $discountTotal,
                    'shipping_total' => $shipping,
                    'grand_total' => $grandTotal,
                    'coupon_code' => $couponCode,
                    'promotion_id' => $primaryPromotionId,
                    'payment_method' => 'bank_transfer',
                    'payment_receipt_path' => is_string($receiptPath) ? $receiptPath : null,
                    'payment_receipt_disk' => 'r2',
                    'payment_receipt_uploaded_at' => $receiptPath !== null ? ($row->updatedAt ?? null) : null,
                    'placed_at' => $placedAt,
                    'created_at' => $row->createdAt ?? $placedAt,
                    'updated_at' => $row->updatedAt ?? $placedAt,
                ],
            );

            $this->stampLifecycleTimestamps($order, $state, $row);
            $this->syncOrderPromotions($order, $linkedPromotionIds, $discountTotal, $adjustmentPromotions);

            // Legacy orders arrive mid-lifecycle: record their imported state so the admin timeline
            // has an origin entry. Existing entries are never duplicated on rerun.
            $hasHistory = $order->statusHistories()->where('to_state', $state->value)->exists();
            if (! $hasHistory) {
                $order->statusHistories()->create([
                    'from_state' => null,
                    'to_state' => $state,
                    'actor_type' => 'system',
                    'note' => 'Migrated from Vendure (legacy state: '.($row->state ?? 'unknown').').',
                    'created_at' => $placedAt,
                ]);
            }

            // Rebuild items only when absent so reruns stay idempotent.
            if ($order->items()->count() === 0) {
                foreach ($linesForOrder as $line) {
                    $laravelVariantId = isset($line->productVariantId) ? ($variantMap[(string) $line->productVariantId] ?? null) : null;
                    $variant = $laravelVariantId !== null ? ProductVariant::withTrashed()->with('product')->find($laravelVariantId) : null;
                    $qty = max(1, (int) ($line->quantity ?? 1));
                    $unitPrice = $this->toIdr((int) ($line->listPrice ?? 0), $divideMinorUnits);
                    $lineDiscount = $lineDiscountById[(string) ($line->id ?? spl_object_id($line))] ?? 0;

                    OrderItem::query()->create([
                        'order_id' => $order->id,
                        'product_id' => $variant?->product_id,
                        'product_variant_id' => $variant?->id,
                        'product_name' => $variant?->product !== null ? (string) $variant->product->getTranslation('name', 'id') : 'Legacy Product',
                        'variant_name' => $variant !== null ? (string) $variant->getTranslation('name', 'id') : 'Default',
                        'sku' => $variant !== null ? $variant->sku : 'LEGACY',
                        'unit_price' => $unitPrice,
                        'discount_amount' => $lineDiscount,
                        'quantity' => $qty,
                        'line_total' => max(0, ($unitPrice * $qty) - $lineDiscount),
                        'weight' => $variant !== null ? $variant->effectiveWeight() : 0,
                    ]);
                }
            }

            $count++;
        }

        return $count;
    }

    /**
     * Keep the legacy order code, unless a native Karima order already owns it. Reruns keep the
     * code the migrated order already holds so the suffix never drifts (KRM-A-2 must not become KRM-A-3).
     */
    private function resolveOrderCode(string $code, string $vendureId): string
    {
        $existing = Order::query()->where('vendure_id', $vendureId)->value('code');

        if (is_string($existing) && ($existing === $code || preg_match('/^'.preg_quote($code, '/').'-\d+$/', $existing) === 1)) {
            return $existing;
        }

        $ownedByAnother = fn (string $candidate) => Order::query()
            ->where('code', $candidate)
            ->where(fn ($q) => $q->whereNull('vendure_id')->orWhere('vendure_id', '!=', $vendureId))
            ->exists();

        if (! $ownedByAnother($code)) {
            return $code;
        }

        $suffix = 2;
        while ($ownedByAnother("{$code}-{$suffix}")) {
            $suffix++;
        }

        Log::warning("Vendure ETL: order code '{$code}' already used in Laravel, legacy order {$vendureId} becomes '{$code}-{$suffix}'.");

        return "{$code}-{$suffix}";
    }

    private function stampLifecycleTimestamps(Order $order, OrderState $state, stdClass $row): void
    {
        $placed = $row->orderPlacedAt ?? $row->createdAt ?? now();
        $paidAt = match ($state) {
            OrderState::Paid, OrderState::Processing, OrderState::Shipped, OrderState::Delivered => $placed,
            default => null,
        };
        $shippedAt = in_array($state, [OrderState::Shipped, OrderState::Delivered], true) ? $placed : null;
        $deliveredAt = $state === OrderState::Delivered ? $placed : null;
        $cancelledAt = $state === OrderState::Cancelled ? ($row->updatedAt ?? $placed) : null;

        $order->forceFill([
            'paid_at' => $order->paid_at ?? $paidAt,
            'shipped_at' => $order->shipped_at ?? $shippedAt,
            'delivered_at' => $order->delivered_at ?? $deliveredAt,
            'cancelled_at' => $order->cancelled_at ?? $cancelledAt,
        ])->saveQuietly();
    }

    /**
     * Migrate Vendure draft carts (state = AddingItems) so visitors who were mid-checkout keep their basket.
     *
     * @param  array<string, int>  $variantMap
     */
    private function migrateDraftCarts(ConnectionInterface $source, string $conn, array $variantMap): int
    {
        $schema = Schema::connection($conn);
        if (! $schema->hasTable('order') || ! $schema->hasTable('order_line')) {
            return 0;
        }

        $carts = $source->table('order')
            ->where('state', 'AddingItems')
            ->where('updatedAt', '>=', now()->subDays(14))
            ->get();

        if ($carts->isEmpty()) {
            return 0;
        }

        $count = 0;
        foreach ($carts as $row) {
            $lines = $source->table('order_line')->where('orderId', $row->id)->get();
            $valid = 0;

            // Idempotent by session key: a rerun reuses (and repopulates) the same cart instead of
            // creating a duplicate basket for the same legacy order.
            $cart = Cart::query()->updateOrCreate(
                ['session_id' => 'vendure-'.$row->id],
                ['user_id' => null, 'coupon_code' => $this->firstCouponCode($row->couponCodes ?? null)],
            );

            foreach ($lines as $line) {
                $variantId = $variantMap[(string) ($line->productVariantId ?? '')] ?? null;
                if ($variantId === null || (int) ($line->quantity ?? 0) <= 0) {
                    continue;
                }
                CartItem::query()->updateOrCreate(
                    ['cart_id' => $cart->id, 'product_variant_id' => $variantId],
                    ['quantity' => (int) $line->quantity],
                );
                $valid++;
            }

            if ($valid === 0) {
                $cart->delete();

                continue;
            }

            $count++;
        }

        return $count;
    }

    private function migrateArticles(ConnectionInterface $source, string $conn): int
    {
        if (! Schema::connection($conn)->hasTable('article')) {
            return 0;
        }

        $count = 0;
        foreach ($source->table('article')->get() as $row) {
            $vid = (string) $row->id;
            $slug = $this->uniqueSlug((string) ($row->slug ?? ''), $vid, 'article');
            Article::query()->updateOrCreate(
                ['vendure_id' => $vid],
                [
                    'slug' => $slug,
                    'title' => (string) ($row->title ?? ''),
                    'excerpt' => null,
                    'body' => (string) ($row->body ?? ''),
                    'is_published' => (bool) ($row->isPublished ?? false),
                    'published_at' => $row->createdAt ?? now(),
                    'created_at' => $row->createdAt ?? now(),
                    'updated_at' => $row->updatedAt ?? now(),
                ],
            );
            $count++;
        }

        return $count;
    }

    private function migratePages(ConnectionInterface $source, string $conn): int
    {
        if (! Schema::connection($conn)->hasTable('page')) {
            return 0;
        }

        $count = 0;
        foreach ($source->table('page')->get() as $row) {
            $vid = (string) $row->id;
            Page::query()->updateOrCreate(
                ['vendure_id' => $vid],
                [
                    'slug' => $this->uniqueSlug((string) ($row->slug ?? ''), $vid, 'page'),
                    'title' => (string) ($row->title ?? ''),
                    'body' => (string) ($row->body ?? ''),
                    'is_published' => (bool) ($row->isPublished ?? false),
                ],
            );
            $count++;
        }

        return $count;
    }

    /**
     * @param  array<string, int>  $collectionMap
     */
    private function migrateHomepageEntities(ConnectionInterface $source, string $conn, array $collectionMap): int
    {
        $schema = Schema::connection($conn);
        $count = 0;

        if ($schema->hasTable('hero_banner')) {
            foreach ($source->table('hero_banner')->get() as $row) {
                HeroBanner::query()->updateOrCreate(
                    ['vendure_id' => (string) $row->id],
                    [
                        'image_url' => (string) ($row->imageUrl ?? ''),
                        'mobile_image_url' => (string) ($row->mobileImageUrl ?? ''),
                        'headline' => (string) ($row->headline ?? ''),
                        'subtitle' => (string) ($row->subtitle ?? ''),
                        'cta_text' => (string) ($row->ctaText ?? 'Shop Collection'),
                        'cta_link' => (string) ($row->ctaLink ?? '/collections/all'),
                        'is_active' => (bool) ($row->isActive ?? true),
                        'sort_order' => (int) ($row->sortOrder ?? 0),
                    ],
                );
                $count++;
            }
        }

        if ($schema->hasTable('promo_banner')) {
            foreach ($source->table('promo_banner')->get() as $row) {
                PromoBanner::query()->updateOrCreate(
                    ['vendure_id' => (string) $row->id],
                    [
                        'image_url' => (string) ($row->imageUrl ?? ''),
                        'title' => (string) ($row->title ?? ''),
                        'description' => isset($row->description) ? (string) $row->description : null,
                        'link_url' => isset($row->linkUrl) ? (string) $row->linkUrl : null,
                        'is_active' => (bool) ($row->isActive ?? true),
                        'sort_order' => (int) ($row->sortOrder ?? 0),
                        'start_date' => $row->startDate ?? null,
                        'end_date' => $row->endDate ?? null,
                    ],
                );
                $count++;
            }
        }

        if ($schema->hasTable('popup_banner')) {
            foreach ($source->table('popup_banner')->get() as $row) {
                PopupBanner::query()->updateOrCreate(
                    ['vendure_id' => (string) $row->id],
                    [
                        'image_url' => (string) ($row->imageUrl ?? ''),
                        'title' => (string) ($row->title ?? ''),
                        'description' => isset($row->description) ? (string) $row->description : null,
                        'link_url' => isset($row->linkUrl) ? (string) $row->linkUrl : null,
                        'is_active' => (bool) ($row->isActive ?? true),
                        'start_date' => $row->startDate ?? null,
                        'end_date' => $row->endDate ?? null,
                        'frequency' => (string) ($row->frequency ?? 'once_per_session'),
                        'delay' => (int) ($row->delay ?? 3),
                    ],
                );
                $count++;
            }
        }

        if ($schema->hasTable('featured_collection')) {
            foreach ($source->table('featured_collection')->get() as $row) {
                $cid = $collectionMap[(string) ($row->collectionId ?? '')] ?? null;
                if ($cid === null) {
                    continue;
                }

                FeaturedCollection::query()->updateOrCreate(
                    ['vendure_id' => (string) $row->id],
                    [
                        'collection_id' => $cid,
                        'sort_order' => (int) ($row->sortOrder ?? 0),
                        'is_active' => (bool) ($row->isActive ?? true),
                    ],
                );
                $count++;
            }
        }

        if ($schema->hasTable('site_settings')) {
            $legacySetting = $source->table('site_settings')->first();
            if ($legacySetting !== null) {
                $updates = array_filter([
                    'under_construction' => (bool) ($legacySetting->underConstruction ?? false),
                    'countdown_date' => $legacySetting->countdownDate ?? null,
                ], fn ($v) => $v !== null);

                SiteSetting::current()->update($updates);
            }
        }

        return $count;
    }

    /**
     * @param  array<string, int>  $productMap
     * @param  array<string, int>  $customerToUserMap
     */
    private function migrateReviews(ConnectionInterface $source, string $conn, array $productMap, array $customerToUserMap): int
    {
        if (! Schema::connection($conn)->hasTable('product_review')) {
            return 0;
        }

        $count = 0;
        $skippedDuplicates = 0;
        foreach ($source->table('product_review')->get() as $row) {
            $productId = $productMap[(string) ($row->productId ?? '')] ?? null;
            if ($productId === null) {
                continue;
            }

            $userId = isset($row->customerId) ? ($customerToUserMap[(string) $row->customerId] ?? null) : null;

            // product_reviews.product_id+user_id is unique; a second legacy review from the same
            // customer on the same product would abort the whole migration, so skip it instead.
            if ($userId !== null) {
                $existing = ProductReview::query()
                    ->where('product_id', $productId)
                    ->where('user_id', $userId)
                    ->where(fn ($q) => $q->whereNull('vendure_id')->orWhere('vendure_id', '!=', (string) $row->id))
                    ->first();
                if ($existing !== null) {
                    $skippedDuplicates++;

                    continue;
                }
            }

            $state = match (strtolower((string) ($row->state ?? 'pending'))) {
                'approved' => ReviewState::Approved,
                'rejected' => ReviewState::Rejected,
                default => ReviewState::Pending,
            };

            ProductReview::query()->updateOrCreate(
                ['vendure_id' => (string) $row->id],
                [
                    'product_id' => $productId,
                    'user_id' => $userId,
                    'author_name' => isset($row->authorName) ? (string) $row->authorName : null,
                    'summary' => (string) ($row->summary ?? ''),
                    'body' => (string) ($row->body ?? ''),
                    'rating' => max(1, min(5, (int) ($row->rating ?? 5))),
                    'state' => $state,
                ],
            );
            $count++;
        }

        if ($skippedDuplicates > 0) {
            Log::info("Vendure ETL: {$skippedDuplicates} review(s) skipped — another review already exists for that product by the same customer.");
        }

        return $count;
    }

    /**
     * @param  array<string, int>  $customerToUserMap
     * @param  array<string, int>  $variantMap
     */
    private function migrateWishlist(ConnectionInterface $source, string $conn, array $customerToUserMap, array $variantMap): int
    {
        if (! Schema::connection($conn)->hasTable('wishlist_item')) {
            return 0;
        }

        $count = 0;
        $orphans = 0;
        foreach ($source->table('wishlist_item')->get() as $row) {
            $userId = $customerToUserMap[(string) ($row->customerId ?? '')] ?? null;
            $variantId = $variantMap[(string) ($row->productVariantId ?? '')] ?? null;
            if ($userId === null || $variantId === null) {
                $orphans++;

                continue;
            }

            WishlistItem::query()->firstOrCreate([
                'user_id' => $userId,
                'product_variant_id' => $variantId,
            ]);
            $count++;
        }

        if ($orphans > 0) {
            Log::info("Vendure ETL: {$orphans} wishlist item(s) skipped (deleted customer or variant).");
        }

        return $count;
    }

    private function migrateNewsletter(ConnectionInterface $source, string $conn): int
    {
        if (! Schema::connection($conn)->hasTable('newsletter_subscription')) {
            return 0;
        }

        $count = 0;
        foreach ($source->table('newsletter_subscription')->get() as $row) {
            $email = strtolower(trim((string) ($row->email ?? '')));
            if ($email === '') {
                continue;
            }

            NewsletterSubscription::query()->updateOrCreate(
                ['email' => $email],
                [
                    'is_verified' => (bool) ($row->isVerified ?? false),
                    'verified_at' => (bool) ($row->isVerified ?? false) ? now() : null,
                ],
            );
            $count++;
        }

        return $count;
    }

    private function countMigratableCollections(ConnectionInterface $source, Builder $schema): int
    {
        if (! $schema->hasTable('collection')) {
            return 0;
        }

        $rootIds = $schema->hasTable('collection_translation')
            ? $source->table('collection_translation')->where('slug', '__root_collection__')->pluck('baseId')->map(fn ($id) => (string) $id)->all()
            : [];

        return $source->table('collection')
            ->get()
            ->filter(fn ($row) => ! in_array((string) $row->id, $rootIds, true))
            ->count();
    }

    /**
     * Reviews the ETL can actually store: product must be migrated, and the
     * (product_id, user_id) unique index allows one review per customer per product.
     */
    private function countMigratableReviews(ConnectionInterface $source, Builder $schema): int
    {
        if (! $schema->hasTable('product_review')) {
            return 0;
        }

        $productIds = $schema->hasTable('product')
            ? array_map('strval', $source->table('product')->pluck('id')->all())
            : [];
        $productIds = array_flip($productIds);

        $customerEmails = [];
        if ($schema->hasTable('customer')) {
            $query = $source->table('customer');
            if ($schema->hasColumn('customer', 'deletedAt')) {
                $query->whereNull('deletedAt');
            }

            foreach ($query->get() as $customer) {
                $email = strtolower(trim((string) ($customer->emailAddress ?? '')));
                if ($email !== '') {
                    $customerEmails[(string) $customer->id] = $email;
                }
            }
        }

        $seen = [];
        $count = 0;

        foreach ($source->table('product_review')->orderBy('id')->get() as $row) {
            if (! isset($productIds[(string) ($row->productId ?? '')])) {
                continue;
            }

            $email = isset($row->customerId) ? ($customerEmails[(string) $row->customerId] ?? null) : null;
            if ($email !== null) {
                $key = (string) $row->productId.'|'.$email;
                if (isset($seen[$key])) {
                    continue;
                }

                $seen[$key] = true;
            }

            $count++;
        }

        return $count;
    }

    private function countMigratableAddresses(ConnectionInterface $source, Builder $schema): int
    {
        if (! $schema->hasTable('address') || ! $schema->hasTable('customer')) {
            return 0;
        }

        $consumerIds = $source->table('customer')
            ->whereNull('deletedAt')
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();

        $seen = [];
        $count = 0;

        foreach ($source->table('address')->get() as $row) {
            if (! in_array((string) ($row->customerId ?? ''), $consumerIds, true)) {
                continue;
            }

            $key = implode('|', [(string) $row->customerId, (string) ($row->streetLine1 ?? ''), (string) ($row->postalCode ?? '')]);
            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $count++;
        }

        return $count;
    }

    private function firstShippingLineCourier(stdClass $order, ConnectionInterface $source, Builder $schema): ?string
    {
        if (! $schema->hasTable('shipping_line') || ! $schema->hasTable('shipping_method')) {
            return null;
        }

        $line = $source->table('shipping_line')->where('orderId', $order->id)->first();
        if ($line === null) {
            return null;
        }

        return isset($line->shippingMethodId)
            ? $source->table('shipping_method')->where('id', $line->shippingMethodId)->value('code')
            : null;
    }

    /**
     * Return the set of Vendure user IDs that hold an administrative role.
     *
     * Vendure stores RBAC in `role` + `user_roles_user` (pivot userId/roleId) and optionally an
     * `administrator` table keyed by userId. Any of those three is enough: a dump may omit some.
     *
     * @return list<string>
     */
    private function vendureAdminUserIds(ConnectionInterface $source, Builder $schema): array
    {
        $ids = [];

        if ($schema->hasTable('role') && $schema->hasTable('user_roles_user')) {
            $roleCodes = $source->table('role')->pluck('code', 'id')->all();

            foreach ($source->table('user_roles_user')->get() as $pivot) {
                $roleCode = strtolower((string) ($roleCodes[(string) ($pivot->roleId ?? '')] ?? ''));
                if (str_contains($roleCode, 'admin') || str_contains($roleCode, 'super')) {
                    $ids[(string) $pivot->userId] = true;
                }
            }
        }

        if ($schema->hasTable('administrator')) {
            foreach ($source->table('administrator')->get() as $admin) {
                if (isset($admin->userId)) {
                    $ids[(string) $admin->userId] = true;
                }
            }
        }

        return array_map('strval', array_keys($ids));
    }

    /**
     * Load Vendure *_translation table rows grouped by baseId and field -> locale.
     *
     * @param  list<string>|null  $baseIds  when given, only these base rows are loaded
     * @return array<string, array<string, array<string, string>>>
     */
    private function loadTranslations(ConnectionInterface $source, string $conn, string $table, ?array $baseIds = null): array
    {
        if (! Schema::connection($conn)->hasTable($table)) {
            return [];
        }

        $query = $source->table($table);
        if ($baseIds !== null) {
            $baseIds = array_values(array_filter($baseIds, static fn ($id): bool => $id !== ''));
            if ($baseIds === []) {
                return [];
            }
            $query->whereIn('baseId', $baseIds);
        }

        $rows = $query->get();
        $grouped = [];
        foreach ($rows as $row) {
            $baseId = (string) ($row->baseId ?? '');
            $lang = (string) ($row->languageCode ?? 'id');
            if ($baseId === '') {
                continue;
            }

            foreach (['name', 'slug', 'description'] as $field) {
                $value = trim((string) ($row->{$field} ?? ''));
                if ($value !== '') {
                    $grouped[$baseId][$field][$lang] = $value;
                }
            }
        }

        return $grouped;
    }

    /**
     * Build a two-locale name array, copying the only available locale into the empty slot.
     *
     * @param  array<string, string>  $byLocale
     * @return array<string, string>
     */
    private function localisedName(array $byLocale, string $fallback): array
    {
        return $this->localisedLabel($byLocale, $fallback);
    }

    /**
     * @param  array<string, string>  $byLocale
     * @return array<string, string>
     */
    private function localisedLabel(array $byLocale, string $fallback): array
    {
        $filled = $this->firstFilled($byLocale) ?? $fallback;

        $out = [];
        foreach (self::LOCALES as $locale) {
            $out[$locale] = $byLocale[$locale] ?? $filled;
        }

        return $out;
    }

    /**
     * @param  array<string, string>  $byLocale
     * @return array<string, string>|null
     */
    private function localisedDescription(array $byLocale): ?array
    {
        $filled = $this->firstFilled($byLocale);
        if ($filled === null) {
            return null;
        }

        $out = [];
        foreach (self::LOCALES as $locale) {
            $out[$locale] = $byLocale[$locale] ?? $filled;
        }

        return $out;
    }

    /**
     * Variant names in Vendure are single strings; the storefront shows variant.name[locale].
     *
     * @param  array<string, string>  $byLocale
     * @return array<string, string>
     */
    private function localisedVariantName(array $byLocale, string $sku): array
    {
        return $this->localisedLabel($byLocale, $sku);
    }

    /**
     * @param  array<string, string>  $byLocale
     */
    private function firstFilled(array $byLocale): ?string
    {
        foreach (['id', 'en'] as $locale) {
            if (isset($byLocale[$locale]) && $byLocale[$locale] !== '') {
                return $byLocale[$locale];
            }
        }

        foreach ($byLocale as $value) {
            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }

    private function uniqueSlug(string $slug, string $vendureId, string $kind): string
    {
        $slug = trim($slug);
        if ($slug === '') {
            $slug = "{$kind}-{$vendureId}";
        }

        if (isset($this->usedSlugs[$slug])) {
            if ($this->usedSlugs[$slug] !== $vendureId) {
                $suffix = 2;
                while (isset($this->usedSlugs[$slug.'-'.$suffix])) {
                    $suffix++;
                }
                Log::info("Vendure ETL: {$kind} slug '{$slug}' was taken, using '{$slug}-{$suffix}'.");
                $slug = $slug.'-'.$suffix;
            }
        }

        $this->usedSlugs[$slug] = $vendureId;

        return $slug;
    }

    /**
     * Build variant SKUs the same way the Karima admin does: PRODUCT-SLUG followed by the option value
     * codes (e.g. ABAYA-MEDINA-BLK-M). Colour codes in Vendure are usually hex, so their readable name is
     * used instead of the raw hex value.
     *
     * @param  list<string>|null  $variantIds  when given, only these variants are computed
     * @return array<string, list<string>> vendure variant id -> ordered SKU parts
     */
    private function variantSkuParts(ConnectionInterface $source, string $conn, ?array $variantIds = null): array
    {
        $schema = Schema::connection($conn);
        if (! $schema->hasTable('product_variant_options_product_option')
            || ! $schema->hasTable('product_option')
            || ! $schema->hasTable('product_option_group')) {
            return [];
        }

        $pairs = [];
        $pivotQuery = $source->table('product_variant_options_product_option')->orderBy('productVariantId');
        if ($variantIds !== null) {
            $variantIds = array_values(array_filter($variantIds, static fn ($id): bool => $id !== ''));
            if ($variantIds === []) {
                return [];
            }
            $pivotQuery->whereIn('productVariantId', $variantIds);
        }

        $optionIds = [];
        foreach ($pivotQuery->get() as $pivot) {
            $pairs[(string) ($pivot->productVariantId ?? '')][] = (string) ($pivot->productOptionId ?? '');
            $optionIds[(string) ($pivot->productOptionId ?? '')] = true;
        }

        if ($pairs === []) {
            return [];
        }

        $translations = $this->loadTranslations($source, $conn, 'product_option_translation', array_keys($optionIds));

        $options = [];
        foreach ($source->table('product_option')->whereIn('id', array_keys($optionIds))->orderBy('id')->get() as $optionRow) {
            $oid = (string) $optionRow->id;
            $options[$oid] = [
                'group' => (int) ($optionRow->groupId ?? 0),
                'order' => (int) $optionRow->id,
                'part' => $this->skuPartFromOption((string) ($optionRow->code ?? ''), $translations[$oid]['name'] ?? []),
            ];
        }

        $parts = [];
        foreach ($pairs as $vid => $itemIds) {
            $items = [];
            foreach ($itemIds as $oid) {
                if (isset($options[$oid])) {
                    $items[] = $options[$oid];
                }
            }
            usort($items, static fn (array $a, array $b): int => [$a['group'], $a['order']] <=> [$b['group'], $b['order']]);

            $list = [];
            foreach ($items as $item) {
                if ($item['part'] !== '') {
                    $list[] = $item['part'];
                }
            }
            $parts[$vid] = $list;
        }

        return $parts;
    }

    /**
     * @param  array<string, string>  $nameByLocale
     */
    private function skuPartFromOption(string $code, array $nameByLocale): string
    {
        if (str_starts_with($code, '#')) {
            $name = $this->firstFilled($nameByLocale);

            return $name !== null ? strtoupper(Str::slug($name)) : strtoupper(Str::slug($code));
        }

        return strtoupper(Str::slug($code));
    }

    /**
     * @param  list<string>  $parts
     */
    private function buildVariantSku(string $productSlug, array $parts): string
    {
        $prefix = strtoupper(Str::slug($productSlug !== '' ? $productSlug : 'PRD'));
        $parts = array_values(array_filter($parts, static fn (string $part): bool => $part !== ''));

        return $parts === [] ? "{$prefix}-DEF" : $prefix.'-'.implode('-', $parts);
    }

    /**
     * @param  array<string, bool>  $usedSkus
     */
    private function uniqueSku(string $sku, string $vendureId, array &$usedSkus): string
    {
        $sku = trim($sku);
        if ($sku === '') {
            $sku = 'SKU-LEGACY-'.$vendureId;
        }

        $candidate = $sku;
        $suffix = 1;
        while (isset($usedSkus[$candidate]) || $this->skuTakenByAnotherVariant($candidate, $vendureId)) {
            $suffix++;
            $candidate = $sku.'-'.$suffix;
        }

        $usedSkus[$candidate] = true;

        return $candidate;
    }

    private function skuTakenByAnotherVariant(string $sku, string $vendureId): bool
    {
        return ProductVariant::withTrashed()
            ->where('sku', $sku)
            ->where(function ($q) use ($vendureId): void {
                $q->whereNull('vendure_id')->orWhere('vendure_id', '!=', $vendureId);
            })
            ->exists();
    }

    private function optionGroupLabel(string $code): string
    {
        return match ($code) {
            'color', 'colour' => 'Warna',
            'size' => 'Ukuran',
            default => Str::headline($code !== '' ? $code : 'Opsi'),
        };
    }

    /**
     * A dimension is a colour picker when Vendure tags it "color"/"colour" or when it has no code but
     * a "Color"/"Warna" label (legacy groups store the name only).
     */
    private function isColorDimension(string $code, string $label): bool
    {
        $normalizedCode = strtolower(trim($code));
        if (in_array($normalizedCode, ['color', 'colour', 'warna'], true)) {
            return true;
        }

        $normalizedLabel = strtolower(trim($label));

        return in_array($normalizedLabel, ['color', 'colour', 'warna'], true)
            || str_contains($normalizedLabel, 'color')
            || str_contains($normalizedLabel, 'colour')
            || str_contains($normalizedLabel, 'warna');
    }

    private function optionValueLabel(string $code): string
    {
        if (str_starts_with($code, '#')) {
            return $code;
        }

        return Str::headline($code !== '' ? $code : 'Nilai');
    }

    /**
     * Resolve the ColorSwatch identity (label + slug) an option value maps to. Vendure keeps the
     * readable label in the translation and falls back to the raw code when it is missing.
     *
     * @param  array<string, array<string, string>>  $trans
     * @return array{label: string, slug: string}|null
     */
    private function optionSwatchKey(array $trans, string $code): ?array
    {
        $label = $this->firstFilled($trans['name'] ?? []) ?? $code;
        $slug = Str::slug($label);

        return $slug !== '' ? ['label' => $label, 'slug' => $slug] : null;
    }

    private function toIdr(int $amount, bool $divideMinorUnits): int
    {
        return $divideMinorUnits ? (int) round($amount / 100) : $amount;
    }

    private function mapOrderState(string $vendureState): OrderState
    {
        return match ($vendureState) {
            'PaymentAuthorized' => OrderState::PaymentSubmitted,
            'PaymentSettled' => OrderState::Paid,
            'PartiallyShipped', 'Shipped' => OrderState::Shipped,
            'Delivered' => OrderState::Delivered,
            'Cancelled' => OrderState::Cancelled,
            default => OrderState::AwaitingPayment,
        };
    }

    /**
     * Stream the legacy Vendure catalog as import-ready spreadsheet rows (1 row = 1 variant),
     * shaped exactly like ProductSpreadsheetSchema::headers(). Reads only the legacy connection:
     * nothing is written to the Karima tables, so the export works before or without the ETL.
     *
     * Products are streamed one page at a time so memory stays flat on large catalogs: only the
     * rows belonging to the current page are loaded, never the whole variant/translation tables.
     *
     * @return Generator<int, list<bool|float|int|string|null>>
     */
    public function exportCatalogRows(string $sourceConnection = 'vendure', bool $divideMinorUnits = true, bool $includeDeleted = false): Generator
    {
        $source = DB::connection($sourceConnection);
        $this->assertSourceIsReachable($source);
        $schema = Schema::connection($sourceConnection);

        // Fresh slug state so repeated exports on one instance stay deterministic.
        $this->usedSlugs = [];

        // Claim slugs already taken in Karima (read-only) so an export run after the taxonomy step
        // never hands a collection slug to a product, or reuses one for a different Vendure entity.
        if (Schema::hasTable('collections')) {
            foreach (Collection::query()->whereNotNull('slug')->get(['slug', 'vendure_id']) as $collection) {
                $this->usedSlugs[(string) $collection->slug] = (string) ($collection->vendure_id ?? '');
            }
        }

        // Reference maps that stay small relative to the catalog (one row per entity, not per variant).
        $collectionTranslations = $this->loadTranslations($source, $sourceConnection, 'collection_translation');
        $groupTranslations = $this->loadTranslations($source, $sourceConnection, 'product_option_group_translation');
        $valueTranslations = $this->loadTranslations($source, $sourceConnection, 'product_option_translation');

        $assetPaths = [];
        if ($schema->hasTable('asset')) {
            foreach ($source->table('asset')->get() as $row) {
                $preview = trim((string) ($row->preview ?? ''));
                $assetPaths[(string) $row->id] = $preview !== '' ? $preview : (string) ($row->source ?? '');
            }
        }

        // Collections share the slug namespace with products (same rule as migrateCollections).
        $collectionSlugs = [];
        if ($schema->hasTable('collection')) {
            foreach ($source->table('collection')->orderBy('id')->get() as $row) {
                $vid = (string) $row->id;
                $slug = $this->firstFilled($collectionTranslations[$vid]['slug'] ?? []) ?? "collection-{$vid}";
                if ($slug === '__root_collection__') {
                    continue;
                }
                $collectionSlugs[$vid] = $this->uniqueSlug($slug, $vid, 'collection');
            }
        }

        // Index only (id, deleted) so the live-first order stays stable across pages without
        // materialising every product row up front.
        $productIndex = [];
        foreach ($source->table('product')->select(['id', 'deletedAt'])->get() as $row) {
            $productIndex[] = ['id' => (string) $row->id, 'deleted' => $row->deletedAt !== null];
        }
        usort($productIndex, static fn (array $a, array $b): int => [(int) $a['deleted'], (int) $a['id']] <=> [(int) $b['deleted'], (int) $b['id']]);

        // One registry for the whole file: the importer rejects a SKU that is duplicated in the file,
        // so the export must never emit the same SKU twice across different products either.
        $usedSkus = [];

        foreach (array_chunk($productIndex, self::EXPORT_PAGE_SIZE) as $page) {
            $productIds = array_column($page, 'id');

            $products = $source->table('product')->whereIn('id', $productIds)->get()
                ->keyBy(static fn ($row): string => (string) $row->id);

            $productTranslations = $this->loadTranslations($source, $sourceConnection, 'product_translation', $productIds);

            $variantsByProduct = [];
            $variantIds = [];
            if ($schema->hasTable('product_variant')) {
                foreach ($source->table('product_variant')->whereIn('productId', $productIds)->orderBy('id')->get() as $variant) {
                    $variantIds[] = (string) $variant->id;
                    $variantsByProduct[(string) ($variant->productId ?? '')][] = $variant;
                }
            }

            $variantTranslations = $this->loadTranslations($source, $sourceConnection, 'product_variant_translation', $variantIds);

            $prices = [];
            $stocks = [];
            $optionPairs = [];
            $collectionsByProduct = [];
            $galleries = [];

            if ($variantIds !== []) {
                if ($schema->hasTable('product_variant_price')) {
                    foreach ($source->table('product_variant_price')->whereIn('variantId', $variantIds)->get() as $row) {
                        $prices[(string) $row->variantId] = (int) ($row->price ?? 0);
                    }
                }

                if ($schema->hasTable('stock_level')) {
                    foreach ($source->table('stock_level')->whereIn('productVariantId', $variantIds)->get() as $row) {
                        $vid = (string) $row->productVariantId;
                        $stocks[$vid] = ($stocks[$vid] ?? 0) + (int) ($row->stockOnHand ?? 0);
                    }
                }

                if ($schema->hasTable('product_variant_options_product_option')) {
                    foreach ($source->table('product_variant_options_product_option')->whereIn('productVariantId', $variantIds)->get() as $pivot) {
                        $optionPairs[(string) ($pivot->productVariantId ?? '')][(string) ($pivot->productOptionId ?? '')] = true;
                    }
                }

                if ($schema->hasTable('collection_product_variants_product_variant')) {
                    $variantToProduct = [];
                    foreach ($variantsByProduct as $pid => $variants) {
                        foreach ($variants as $variant) {
                            $variantToProduct[(string) $variant->id] = (string) $pid;
                        }
                    }
                    foreach ($source->table('collection_product_variants_product_variant')->whereIn('productVariantId', $variantIds)->get() as $pivot) {
                        $slug = $collectionSlugs[(string) ($pivot->collectionId ?? '')] ?? null;
                        $pid = $variantToProduct[(string) ($pivot->productVariantId ?? '')] ?? null;
                        if ($slug !== null && $pid !== null) {
                            $collectionsByProduct[$pid][$slug] = true;
                        }
                    }
                }
            }

            if ($schema->hasTable('product_asset')) {
                foreach ($source->table('product_asset')->whereIn('productId', $productIds)->orderBy('position')->get() as $row) {
                    $path = $assetPaths[(string) ($row->assetId ?? '')] ?? '';
                    if ($path !== '') {
                        $galleries[(string) $row->productId][] = $path;
                    }
                }
            }

            $valuesByGroup = [];
            $groupsByProduct = [];
            if ($schema->hasTable('product_option_group') && $schema->hasTable('product_option')) {
                $groups = $source->table('product_option_group')->whereIn('productId', $productIds)->orderBy('id')->get();
                $groupIds = [];
                foreach ($groups as $group) {
                    $groupIds[] = (string) $group->id;
                }

                if ($groupIds !== []) {
                    $optionRows = $source->table('product_option')->whereIn('groupId', $groupIds)->orderBy('id')->get();
                    $optionIds = [];
                    foreach ($optionRows as $optionRow) {
                        $optionIds[] = (string) $optionRow->id;
                    }
                    $chunkValueTranslations = $this->loadTranslations($source, $sourceConnection, 'product_option_translation', $optionIds);

                    foreach ($optionRows as $optionRow) {
                        $oid = (string) $optionRow->id;
                        $code = (string) ($optionRow->code ?? "opt-{$oid}");
                        $label = $this->localisedLabel($chunkValueTranslations[$oid]['name'] ?? [], $this->optionValueLabel($code));
                        $valuesByGroup[(string) ($optionRow->groupId ?? '')][$oid] = $label['en'];
                    }
                }

                foreach ($groups as $group) {
                    $gid = (string) $group->id;
                    $code = (string) ($group->code ?? 'option');
                    $label = $this->localisedLabel($groupTranslations[$gid]['name'] ?? [], $this->optionGroupLabel($code));
                    $groupsByProduct[(string) ($group->productId ?? '')][$gid] = [
                        'name' => $label['en'],
                        'display_type' => $this->isColorDimension($code, $label['en']) ? 'color_swatch' : 'pill',
                        'values' => $valuesByGroup[$gid] ?? [],
                    ];
                }
            }

            $skuParts = $this->variantSkuParts($source, $sourceConnection, $variantIds);

            foreach ($page as $entry) {
                $row = $products[$entry['id']] ?? null;
                if ($row === null) {
                    continue;
                }

                if (! $includeDeleted && $entry['deleted']) {
                    continue;
                }

                $pid = (string) $row->id;
                $trans = $productTranslations[$pid] ?? [];
                $slug = $this->uniqueSlug($this->firstFilled($trans['slug'] ?? []) ?? "product-{$pid}", $pid, 'product');
                $name = $this->localisedName($trans['name'] ?? [], $slug);
                $description = $this->localisedDescription($trans['description'] ?? []) ?? ['id' => '', 'en' => ''];

                $collectionsPipe = implode('|', array_keys($collectionsByProduct[$pid] ?? []));
                $galleryPipe = implode('|', array_values(array_filter($galleries[$pid] ?? [])));
                $imagePath = isset($row->featuredAssetId) ? ($assetPaths[(string) $row->featuredAssetId] ?? '') : '';

                $groups = $groupsByProduct[$pid] ?? [];

                foreach ($variantsByProduct[$pid] ?? [] as $variant) {
                    if (! $includeDeleted && $variant->deletedAt !== null) {
                        continue;
                    }

                    $vid = (string) $variant->id;
                    $vTrans = $variantTranslations[$vid] ?? [];

                    $sku = $this->buildVariantSku($slug, $skuParts[$vid] ?? []);
                    $suffix = 1;
                    $candidate = $sku;
                    while (isset($usedSkus[$candidate])) {
                        $candidate = $sku.'-'.++$suffix;
                    }
                    $usedSkus[$candidate] = true;
                    $sku = $candidate;

                    $variantName = $this->localisedVariantName($vTrans['name'] ?? [], $sku);

                    $slots = [];
                    foreach ($groups as $group) {
                        foreach ($group['values'] as $oid => $label) {
                            if (isset($optionPairs[$vid][$oid])) {
                                $slots[] = [$group['name'], $group['display_type'], $label];

                                continue 2;
                            }
                        }
                    }
                    $slots = array_slice($slots, 0, ProductSpreadsheetSchema::MAX_OPTION_DIMENSIONS);

                    yield [
                        $slug,
                        $name['en'],
                        $name['id'],
                        $description['en'],
                        $description['id'],
                        (bool) ($row->enabled ?? true) ? 1 : 0,
                        0,
                        $collectionsPipe,
                        (int) ($row->customFieldsWeight ?? 0),
                        isset($row->customFieldsLength) ? (int) $row->customFieldsLength : null,
                        isset($row->customFieldsWidth) ? (int) $row->customFieldsWidth : null,
                        isset($row->customFieldsHeight) ? (int) $row->customFieldsHeight : null,
                        $sku,
                        $variantName['en'],
                        $variantName['id'],
                        $this->toIdr($prices[$vid] ?? 0, $divideMinorUnits),
                        null,
                        $stocks[$vid] ?? 0,
                        strtoupper((string) ($variant->trackInventory ?? 'TRUE')) !== 'FALSE' ? 1 : 0,
                        5,
                        (int) ($variant->customFieldsWeight ?? 0),
                        isset($variant->customFieldsLength) ? (int) $variant->customFieldsLength : null,
                        isset($variant->customFieldsWidth) ? (int) $variant->customFieldsWidth : null,
                        isset($variant->customFieldsHeight) ? (int) $variant->customFieldsHeight : null,
                        (bool) ($variant->enabled ?? true) ? 1 : 0,
                        $slots[0][0] ?? '',
                        $slots[0][1] ?? '',
                        $slots[0][2] ?? '',
                        $slots[1][0] ?? '',
                        $slots[1][1] ?? '',
                        $slots[1][2] ?? '',
                        $slots[2][0] ?? '',
                        $slots[2][1] ?? '',
                        $slots[2][2] ?? '',
                        $imagePath,
                        $galleryPipe,
                        isset($variant->featuredAssetId) ? ($assetPaths[(string) $variant->featuredAssetId] ?? '') : '',
                    ];
                }
            }
        }
    }

    /**
     * Run the full migration inside a single transaction so a failure leaves the target untouched.
     *
     * @return array<string, int>
     */
    public function migrateTaxonomy(string $sourceConnection = 'vendure'): array
    {
        $source = DB::connection($sourceConnection);
        $this->assertSourceIsReachable($source);
        $this->usedSlugs = [];

        $assetMap = $this->migrateAssets($source, $sourceConnection);
        $collectionMap = $this->migrateCollections($source, $sourceConnection, $assetMap);
        $swatchCount = count($this->migrateColorSwatches($source, $sourceConnection));

        return [
            'assets' => count($assetMap),
            'collections' => count($collectionMap),
            'color_swatches' => $swatchCount,
        ];
    }

    /**
     * Vendure keeps the hex code in product_option.code while the readable label lives in the
     * translation. Seed the ColorSwatch master from that pair so the CSV importer (which only carries
     * the label) can still resolve color_hex.
     *
     * Hex tones found in the legacy dump are authoritative: a swatch whose code already exists is
     * refreshed with them (multi-tone labels collect every tone across products), while image_path
     * and sort_order stay untouched.
     *
     * @return array<string, int> swatch slug -> laravel color_swatches id
     */
    private function migrateColorSwatches(ConnectionInterface $source, string $conn): array
    {
        $schema = Schema::connection($conn);
        if (! $schema->hasTable('product_option') || ! $schema->hasTable('product_option_translation')) {
            return [];
        }

        $translations = $this->loadTranslations($source, $conn, 'product_option_translation');

        // Aggregate every hex variant that shares a label (e.g. "Dusty Pink" has 3 tones).
        $hexesByCode = [];
        foreach ($source->table('product_option')->orderBy('id')->get() as $row) {
            $code = trim((string) ($row->code ?? ''));
            $hexes = $this->hexesFromCode($code);
            if ($hexes === []) {
                continue;
            }

            $key = $this->optionSwatchKey($translations[(string) $row->id] ?? [], $code);
            if ($key === null) {
                continue;
            }

            $hexesByCode[$key['slug']]['label'] ??= $key['label'];
            foreach ($hexes as $hex) {
                $hexesByCode[$key['slug']]['hexes'][$hex] = true;
            }
        }

        $sort = (int) ColorSwatch::query()->max('sort_order');
        $this->swatchIds = ColorSwatch::query()->pluck('id', 'code')->map(static fn ($id): int => (int) $id)->all();
        $map = [];

        foreach ($hexesByCode as $slug => $item) {
            $colors = array_keys($item['hexes']);
            $swatch = ColorSwatch::query()->where('code', $slug)->first();

            if ($swatch === null) {
                $swatch = ColorSwatch::query()->create([
                    'code' => $slug,
                    'name' => $item['label'],
                    'hex' => $colors[0],
                    'colors' => $colors,
                    'sort_order' => ++$sort,
                ]);
            } else {
                $swatch->update([
                    'name' => $item['label'],
                    'hex' => $colors[0],
                    'colors' => $colors,
                ]);
            }

            $map[$slug] = $swatch->id;
            $this->swatchIds[$slug] = $swatch->id;
        }

        return $map;
    }

    /**
     * Vendure colour codes come as a single hex or a multi-tone list separated by "/", ",", "|", "+"
     * or whitespace ("#d9c8a8/#b89f86"). Every hex-looking part is normalised through ColorSwatch.
     *
     * @return list<string>
     */
    private function hexesFromCode(string $code): array
    {
        $hexes = [];
        foreach (preg_split('/[\s,\/|+]+/', trim($code)) ?: [] as $part) {
            $hex = ColorSwatch::sanitizeHex($part);
            if ($hex !== null) {
                $hexes[$hex] = true;
            }
        }

        return array_keys($hexes);
    }

    /**
     * Migrate Vendure promotions and coupon rules into Karima's promotions table.
     *
     * @param  array<string, int>  $facetValueMap
     * @param  array<string, int>  $variantMap
     * @return array<string, int> vendure promotion id -> laravel promotions id
     */
    private function migratePromotions(
        ConnectionInterface $source,
        string $conn,
        array $facetValueMap,
        array $variantMap,
        bool $divideMinorUnits,
    ): array {
        $schema = Schema::connection($conn);
        if (! $schema->hasTable('promotion')) {
            return [];
        }

        $translations = $schema->hasTable('promotion_translation')
            ? $this->loadTranslations($source, $conn, 'promotion_translation')
            : [];

        $usageCounts = [];
        if ($schema->hasTable('order_promotions_promotion')) {
            $query = $source->table('order_promotions_promotion as opp');
            if ($schema->hasTable('order')) {
                $query->join('order as o', 'o.id', '=', 'opp.orderId')
                    ->where('o.state', '!=', 'AddingItems');
            }
            foreach ($query->select('opp.promotionId', DB::raw('COUNT(*) as total'))->groupBy('opp.promotionId')->get() as $usageRow) {
                $usageCounts[(string) $usageRow->promotionId] = (int) $usageRow->total;
            }
        }

        $variantToProduct = $variantMap !== []
            ? ProductVariant::withTrashed()
                ->whereIn('id', array_values($variantMap))
                ->pluck('product_id', 'id')
                ->map(static fn ($pid): int => (int) $pid)
                ->all()
            : [];

        $hasTargetFacetValueIds = Schema::hasColumn('promotions', 'target_facet_value_ids');

        $map = [];
        foreach ($source->table('promotion')->orderBy('id')->get() as $row) {
            $vid = (string) $row->id;
            $trans = $translations[$vid] ?? [];

            $rawCode = strtoupper(trim((string) ($row->couponCode ?? '')));
            $code = $rawCode !== '' ? $this->resolvePromotionCode($rawCode, $vid) : null;

            $name = $this->firstFilled($trans['name'] ?? []) ?? ($code ?? "Promo #{$vid}");
            $description = $this->firstFilled($trans['description'] ?? []);

            $actions = $this->decodeOperationList($row->actions ?? null);
            $conditions = $this->decodeOperationList($row->conditions ?? null);

            $mapped = $this->mapVendurePromotionOperations(
                $actions,
                $conditions,
                $facetValueMap,
                $variantMap,
                $variantToProduct,
                $divideMinorUnits,
            );

            $isActive = (bool) ($row->enabled ?? false)
                && ($row->deletedAt ?? null) === null
                && $mapped['supported'];

            $attributes = [
                'code' => $code,
                'name' => $name,
                'description' => $description,
                'type' => $mapped['type'],
                'discount_value' => $mapped['discount_value'],
                'min_order_amount' => $mapped['min_order_amount'],
                'target_product_ids' => $mapped['target_product_ids'] !== [] ? $mapped['target_product_ids'] : null,
                'starts_at' => $row->startsAt ?? null,
                'ends_at' => $row->endsAt ?? null,
                'usage_limit' => isset($row->usageLimit) ? (int) $row->usageLimit : null,
                'per_customer_limit' => isset($row->perCustomerUsageLimit) ? (int) $row->perCustomerUsageLimit : null,
                'is_active' => $isActive,
                'is_cleaned_up' => (bool) ($row->customFieldsIscleanedup ?? false),
            ];

            if ($hasTargetFacetValueIds) {
                $attributes['target_facet_value_ids'] = $mapped['target_facet_value_ids'] !== [] ? $mapped['target_facet_value_ids'] : null;
            }

            $promotion = Promotion::query()->updateOrCreate(
                ['vendure_id' => $vid],
                $attributes,
            );

            $promotion->forceFill(['usage_count' => $usageCounts[$vid] ?? 0])->saveQuietly();
            $map[$vid] = $promotion->id;
        }

        return $map;
    }

    /**
     * @param  list<array{code: string, args: array<string, mixed>}>  $actions
     * @param  list<array{code: string, args: array<string, mixed>}>  $conditions
     * @param  array<string, int>  $facetValueMap
     * @param  array<string, int>  $variantMap
     * @param  array<int, int>  $variantToProduct
     * @return array{
     *     type: PromotionType,
     *     discount_value: int,
     *     min_order_amount: int,
     *     target_product_ids: list<int>,
     *     target_facet_value_ids: list<int>,
     *     supported: bool,
     * }
     */
    private function mapVendurePromotionOperations(
        array $actions,
        array $conditions,
        array $facetValueMap,
        array $variantMap,
        array $variantToProduct,
        bool $divideMinorUnits,
    ): array {
        $type = PromotionType::FixedOrder;
        $discountValue = 0;
        $targetProductIds = [];
        $targetFacetValueIds = [];
        $supported = true;

        $action = $actions[0] ?? null;
        if ($action !== null) {
            $args = $action['args'];
            switch ($action['code']) {
                case 'order_fixed_discount':
                    $type = PromotionType::FixedOrder;
                    $discountValue = $this->toIdr((int) ($args['discount'] ?? 0), $divideMinorUnits);
                    break;

                case 'order_percentage_discount':
                    $type = PromotionType::PercentageOrder;
                    $discountValue = (int) ($args['discount'] ?? 0);
                    break;

                case 'products_percentage_discount':
                    $type = PromotionType::SpecificProductsPercentage;
                    $discountValue = (int) ($args['discount'] ?? 0);
                    $targetProductIds = $this->mapVariantIdsToProductIds($args['productVariantIds'] ?? null, $variantMap, $variantToProduct);
                    break;

                case 'facet_based_discount':
                    $type = PromotionType::SpecificProductsPercentage;
                    $discountValue = (int) ($args['discount'] ?? 0);
                    $targetFacetValueIds = $this->mapVendureIds($args['facets'] ?? null, $facetValueMap);
                    break;

                case 'specific_products_fixed_item_discount':
                    $type = PromotionType::SpecificProductsFixedItem;
                    $discountValue = $this->toIdr((int) ($args['amount'] ?? 0), $divideMinorUnits);
                    $targetFacetValueIds = $this->mapVendureIds($args['facetValueIds'] ?? null, $facetValueMap);
                    break;

                case 'order_line_fixed_discount':
                    $type = PromotionType::SpecificProductsFixedItem;
                    $discountValue = $this->toIdr((int) ($args['discount'] ?? 0), $divideMinorUnits);
                    break;

                case 'free_shipping':
                    $type = PromotionType::ShippingDiscount;
                    $discountValue = 0;
                    break;

                default:
                    $supported = false;
                    break;
            }
        } else {
            $supported = false;
        }

        $minOrderAmount = 0;
        foreach ($conditions as $condition) {
            $cArgs = $condition['args'];
            if ($condition['code'] === 'minimum_order_amount') {
                $minOrderAmount = $this->toIdr((int) ($cArgs['amount'] ?? 0), $divideMinorUnits);
            } elseif ($condition['code'] === 'at_least_n_with_facets' && $targetFacetValueIds === []) {
                $targetFacetValueIds = $this->mapVendureIds($cArgs['facets'] ?? null, $facetValueMap);
            } elseif ($condition['code'] === 'contains_products' && $targetProductIds === []) {
                $targetProductIds = $this->mapVariantIdsToProductIds($cArgs['productVariantIds'] ?? null, $variantMap, $variantToProduct);
            }
        }

        return [
            'type' => $type,
            'discount_value' => max(0, $discountValue),
            'min_order_amount' => max(0, $minOrderAmount),
            'target_product_ids' => $targetProductIds,
            'target_facet_value_ids' => $targetFacetValueIds,
            'supported' => $supported,
        ];
    }

    /**
     * @return list<array{code: string, args: array<string, mixed>}>
     */
    private function decodeOperationList(mixed $raw): array
    {
        $decoded = is_string($raw) ? json_decode($raw, true) : (is_array($raw) ? $raw : null);
        if (! is_array($decoded)) {
            return [];
        }

        $operations = [];
        foreach ($decoded as $op) {
            if (! is_array($op) || ! is_string($op['code'] ?? null)) {
                continue;
            }
            $args = [];
            foreach ($op['args'] ?? [] as $arg) {
                if (is_array($arg) && is_string($arg['name'] ?? null)) {
                    $args[$arg['name']] = $arg['value'] ?? null;
                }
            }
            $operations[] = [
                'code' => $op['code'],
                'args' => $args,
            ];
        }

        return $operations;
    }

    /**
     * @param  array<string, int>  $idMap
     * @return list<int>
     */
    private function mapVendureIds(mixed $rawIds, array $idMap): array
    {
        $ids = is_string($rawIds) ? json_decode($rawIds, true) : (is_array($rawIds) ? $rawIds : []);
        if (! is_array($ids)) {
            return [];
        }

        $mapped = [];
        foreach ($ids as $vid) {
            $key = (string) $vid;
            if (isset($idMap[$key])) {
                $mapped[$idMap[$key]] = true;
            }
        }

        return array_keys($mapped);
    }

    /**
     * @param  array<string, int>  $variantMap
     * @param  array<int, int>  $variantToProduct
     * @return list<int>
     */
    private function mapVariantIdsToProductIds(mixed $rawVariantIds, array $variantMap, array $variantToProduct): array
    {
        $mappedVariantIds = $this->mapVendureIds($rawVariantIds, $variantMap);
        $productIds = [];
        foreach ($mappedVariantIds as $variantId) {
            if (isset($variantToProduct[$variantId])) {
                $productIds[$variantToProduct[$variantId]] = true;
            }
        }

        return array_keys($productIds);
    }

    private function resolvePromotionCode(string $code, string $vendureId): string
    {
        $existing = Promotion::query()->where('vendure_id', $vendureId)->value('code');
        if (is_string($existing) && ($existing === $code || preg_match('/^'.preg_quote($code, '/').'-V\d+$/', $existing) === 1)) {
            return $existing;
        }

        $ownedByAnother = Promotion::query()
            ->where('code', $code)
            ->where(function ($q) use ($vendureId): void {
                $q->whereNull('vendure_id')->orWhere('vendure_id', '!=', $vendureId);
            })
            ->exists();

        return $ownedByAnother ? "{$code}-V{$vendureId}" : $code;
    }

    /**
     * @return array{
     *     discount_amount: int,
     *     promotions: array<string, array{name: string, bucket: string, type: PromotionType, discount_amount: int}>
     * }
     */
    private function extractLineAdjustments(mixed $rawAdjustments, bool $divideMinorUnits): array
    {
        $adjustments = is_string($rawAdjustments)
            ? json_decode($rawAdjustments, true)
            : (is_array($rawAdjustments) ? $rawAdjustments : []);

        if (! is_array($adjustments)) {
            return ['discount_amount' => 0, 'promotions' => []];
        }

        $rawDiscount = 0;
        $promotions = [];
        foreach ($adjustments as $adj) {
            if (! is_array($adj)) {
                continue;
            }
            $amount = (int) ($adj['amount'] ?? 0);
            if ($amount >= 0) {
                continue;
            }

            $rawDiscount += abs($amount);
            $adjType = (string) ($adj['type'] ?? '');
            $source = (string) ($adj['adjustmentSource'] ?? '');
            $isPromotion = in_array($adjType, ['PROMOTION', 'DISTRIBUTED_ORDER_PROMOTION'], true)
                || str_starts_with($source, 'PROMOTION:');

            if (! $isPromotion) {
                continue;
            }

            $amountIdr = $this->toIdr(abs($amount), $divideMinorUnits);
            if ($amountIdr <= 0) {
                continue;
            }

            $name = trim((string) ($adj['description'] ?? ''));
            $name = $name !== '' ? $name : 'Vendure Promotion';
            $key = $source !== '' ? $source : $name;
            $isProductBucket = $adjType === 'PROMOTION';

            if (! isset($promotions[$key])) {
                $promotions[$key] = [
                    'name' => $name,
                    'bucket' => $isProductBucket ? 'product' : 'order',
                    'type' => $isProductBucket ? PromotionType::SpecificProductsFixedItem : PromotionType::FixedOrder,
                    'discount_amount' => $amountIdr,
                ];
            } else {
                $promotions[$key]['discount_amount'] += $amountIdr;
            }
        }

        return [
            'discount_amount' => $rawDiscount > 0 ? $this->toIdr($rawDiscount, $divideMinorUnits) : 0,
            'promotions' => $promotions,
        ];
    }

    private function firstCouponCode(mixed $rawCouponCodes): ?string
    {
        if (is_string($rawCouponCodes)) {
            $trimmed = trim($rawCouponCodes);
            if ($trimmed === '' || $trimmed === '[]') {
                return null;
            }
            $decoded = json_decode($trimmed, true);
            $list = is_array($decoded) ? $decoded : explode(',', $trimmed);
        } elseif (is_array($rawCouponCodes)) {
            $list = $rawCouponCodes;
        } else {
            return null;
        }

        foreach ($list as $code) {
            $normalized = strtoupper(trim((string) $code));
            if ($normalized !== '') {
                return $normalized;
            }
        }

        return null;
    }

    /**
     * @param  list<int>  $promotionIds
     * @param  array<string, array{name: string, bucket: string, type: PromotionType, discount_amount: int}>  $adjustmentPromotions
     */
    private function syncOrderPromotions(Order $order, array $promotionIds, int $discountTotal, array $adjustmentPromotions = []): void
    {
        if ($order->appliedPromotions()->exists()) {
            return;
        }

        if ($promotionIds !== []) {
            $promotions = Promotion::query()->whereIn('id', $promotionIds)->get()->keyBy('id');
            $count = count($promotionIds);

            foreach ($promotionIds as $idx => $promotionId) {
                $promotion = $promotions->get($promotionId);
                if ($promotion === null) {
                    continue;
                }

                $allocatedDiscount = $idx === 0 && $count === 1 ? $discountTotal : 0;

                OrderPromotion::query()->create([
                    'order_id' => $order->id,
                    'promotion_id' => $promotion->id,
                    'code' => $promotion->code,
                    'name' => $promotion->name,
                    'type' => $promotion->type,
                    'bucket' => $promotion->type->bucket(),
                    'is_automatic' => $promotion->code === null,
                    'discount_amount' => $allocatedDiscount,
                ]);
            }

            return;
        }

        foreach ($adjustmentPromotions as $promoData) {
            OrderPromotion::query()->create([
                'order_id' => $order->id,
                'promotion_id' => null,
                'code' => null,
                'name' => $promoData['name'],
                'type' => $promoData['type'],
                'bucket' => $promoData['bucket'],
                'is_automatic' => true,
                'discount_amount' => $promoData['discount_amount'],
            ]);
        }
    }

    /**
     * Run the full migration inside a single transaction so a failure leaves the target untouched.
     *
     * @return array<string, int>
     */
    public function migrateAtomically(string $sourceConnection = 'vendure', bool $divideMinorUnits = true): array
    {
        try {
            return DB::transaction(fn () => $this->migrate($sourceConnection, $divideMinorUnits));
        } catch (Throwable $e) {
            Log::error('Vendure ETL transaction rolled back: '.$e->getMessage());

            throw $e;
        }
    }
}
