<?php

use App\Data\Catalog\ProductImportOptions;
use App\Enums\CatalogTransferStatus;
use App\Enums\CatalogTransferType;
use App\Enums\PermissionName;
use App\Enums\ProductImportMode;
use App\Enums\ProductImportStockPolicy;
use App\Enums\StockMovementType;
use App\Enums\SystemRole;
use App\Enums\UserRole;
use App\Filament\Resources\Products\Pages\ImportProducts;
use App\Jobs\ImportProductsJob;
use App\Models\CatalogTransfer;
use App\Models\Collection;
use App\Models\ColorSwatch;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Catalog\ProductExportService;
use App\Services\Catalog\ProductImportService;
use App\Services\Catalog\ProductImportValidator;
use App\Services\Catalog\ProductSpreadsheetSchema;
use App\Services\Catalog\SpreadsheetWriter;
use App\Services\RbacService;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    app(RbacService::class)->sync();
    Filament::setCurrentPanel('admin');
});

/**
 * Helper to build a spreadsheet row map with defaults for cleaner tests.
 *
 * @param  array<string, mixed>  $overrides
 * @return list<bool|float|int|string|null>
 */
function buildImportSpreadsheetRow(array $overrides = []): array
{
    $defaults = array_fill_keys(ProductSpreadsheetSchema::headers(), '');
    $merged = [...$defaults, ...$overrides];

    return array_values($merged);
}

it('performs a full export -> edit -> re-import round-trip for multi-variant products with ColorSwatch linkage', function (): void {
    Storage::fake('local');

    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $admin->assignRole(SystemRole::CatalogInventory->value);

    $collection = Collection::query()->create([
        'slug' => 'gamis-daily',
        'name' => ['en' => 'Daily Gamis', 'id' => 'Gamis Harian'],
    ]);
    $swatch = ColorSwatch::query()->updateOrCreate(
        ['code' => 'mocha'],
        [
            'name' => 'Mocha',
            'hex' => '#8B6F5C',
            'colors' => ['#8B6F5C'],
        ],
    );

    // Write initial XLSX with 1 multi-variant product (2 sizes)
    $initialPath = 'catalog-transfers/uploads/initial-roundtrip.xlsx';
    app(SpreadsheetWriter::class)->writeSingleSheet(
        absolutePath: Storage::disk('local')->path($initialPath),
        format: 'xlsx',
        headers: ProductSpreadsheetSchema::headers(),
        rows: [
            buildImportSpreadsheetRow([
                'product_slug' => 'gamis-aliya',
                'name_en' => 'Aliya Daily Gamis',
                'name_id' => 'Gamis Harian Aliya',
                'collections' => 'gamis-daily',
                'weight_g' => 420,
                'is_enabled' => 1,
                'variant_sku' => 'GMS-ALIYA-MOC-S',
                'price_idr' => 350000,
                'compare_at_price_idr' => 400000,
                'stock_on_hand' => 20,
                'track_inventory' => 1,
                'option1_name' => 'Color',
                'option1_display_type' => 'color_swatch',
                'option1_value' => 'Mocha',
                'option2_name' => 'Size',
                'option2_display_type' => 'pill',
                'option2_value' => 'S',
            ]),
            buildImportSpreadsheetRow([
                'product_slug' => 'gamis-aliya',
                'name_en' => 'Aliya Daily Gamis',
                'name_id' => 'Gamis Harian Aliya',
                'collections' => 'gamis-daily',
                'weight_g' => 420,
                'is_enabled' => 1,
                'variant_sku' => 'GMS-ALIYA-MOC-M',
                'price_idr' => 360000,
                'stock_on_hand' => 15,
                'track_inventory' => 1,
                'option1_name' => 'Color',
                'option1_display_type' => 'color_swatch',
                'option1_value' => 'Mocha',
                'option2_name' => 'Size',
                'option2_display_type' => 'pill',
                'option2_value' => 'M',
            ]),
        ],
    );

    $transfer1 = CatalogTransfer::query()->create([
        'user_id' => $admin->id,
        'type' => CatalogTransferType::ProductImport,
        'format' => 'xlsx',
        'options' => (new ProductImportOptions)->toArray(),
        'source_disk' => 'local',
        'source_path' => $initialPath,
    ]);

    $completed1 = app(ProductImportService::class)->runTransfer($transfer1);

    expect($completed1->status)->toBe(CatalogTransferStatus::Completed);
    expect($completed1->products_created)->toBe(1);
    expect($completed1->variants_created)->toBe(2);

    $product = Product::query()->with(['collections', 'optionGroups.values', 'variants.optionValues'])->where('slug', 'gamis-aliya')->firstOrFail();
    expect($product->collections->pluck('id')->all())->toBe([$collection->id]);
    expect($product->variants)->toHaveCount(2);

    $colorGroup = $product->optionGroups->firstWhere('code', 'color');
    expect($colorGroup)->not->toBeNull();
    expect($colorGroup->display_type)->toBe('color_swatch');
    expect($colorGroup->values->first()?->color_swatch_id)->toBe($swatch->id);
    expect($colorGroup->values->first()?->color_hex)->toBe('#8B6F5C');

    // Initial stock movements logged for both new variants
    expect(StockMovement::query()->where('type', StockMovementType::Initial)->count())->toBe(2);

    // Export back to CSV and verify round-trip re-import updates price while preserving existing stock (ignore_existing)
    $exportedPath = 'catalog-transfers/exports/roundtrip-out.csv';
    app(ProductExportService::class)->exportToPath(Storage::disk('local')->path($exportedPath), 'csv');

    $csvContent = Storage::disk('local')->get($exportedPath);
    // Change price from 350000 -> 375000 and stock from 20 -> 999
    $modifiedCsv = str_replace(',350000,400000,20,', ',375000,420000,999,', (string) $csvContent);
    $reimportPath = 'catalog-transfers/uploads/roundtrip-reimport.csv';
    Storage::disk('local')->put($reimportPath, $modifiedCsv);

    $transfer2 = CatalogTransfer::query()->create([
        'user_id' => $admin->id,
        'type' => CatalogTransferType::ProductImport,
        'format' => 'csv',
        'options' => (new ProductImportOptions(
            mode: ProductImportMode::UpdateOnly,
            stockPolicy: ProductImportStockPolicy::IgnoreExisting,
        ))->toArray(),
        'source_disk' => 'local',
        'source_path' => $reimportPath,
    ]);

    $completed2 = app(ProductImportService::class)->runTransfer($transfer2);

    expect($completed2->status)->toBe(CatalogTransferStatus::Completed);
    expect($completed2->products_updated)->toBe(1);
    expect($completed2->variants_updated)->toBe(2);

    $varS = ProductVariant::query()->where('sku', 'GMS-ALIYA-MOC-S')->firstOrFail();
    expect($varS->price)->toBe(375000);
    expect($varS->compare_at_price)->toBe(420000);
    // Stock NOT overwritten under ignore_existing policy
    expect($varS->stock_on_hand)->toBe(20);
    expect(StockMovement::query()->where('product_variant_id', $varS->id)->count())->toBe(1);
});

it('supports semicolon-delimited CSV and applies overwrite_with_audit and add_delta via InventoryService', function (): void {
    Storage::fake('local');

    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $admin->assignRole(SystemRole::CatalogInventory->value);

    $product = Product::query()->create([
        'slug' => 'khimar-nadia',
        'name' => ['en' => 'Nadia Khimar', 'id' => 'Khimar Nadia'],
        'weight' => 250,
    ]);
    $variant = ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'KHM-NADIA-01',
        'name' => ['en' => 'All Size', 'id' => 'All Size'],
        'price' => 150000,
        'stock_on_hand' => 10,
        'track_inventory' => true,
    ]);

    // Semicolon-delimited CSV with UTF-8 BOM
    $csv = "\xEF\xBB\xBFproduct_slug;variant_sku;price_idr;stock_on_hand\nkhimar-nadia;KHM-NADIA-01;165000;25\n";
    $path = 'catalog-transfers/uploads/semicolon.csv';
    Storage::disk('local')->put($path, $csv);

    // 1. Overwrite with audit
    $tOverwrite = CatalogTransfer::query()->create([
        'user_id' => $admin->id,
        'type' => CatalogTransferType::ProductImport,
        'format' => 'csv',
        'options' => (new ProductImportOptions(
            mode: ProductImportMode::UpdateOnly,
            stockPolicy: ProductImportStockPolicy::OverwriteWithAudit,
        ))->toArray(),
        'source_disk' => 'local',
        'source_path' => $path,
    ]);

    app(ProductImportService::class)->runTransfer($tOverwrite);

    $variant->refresh();
    expect($variant->price)->toBe(165000);
    expect($variant->stock_on_hand)->toBe(25);

    $adjMovement = StockMovement::query()->where('product_variant_id', $variant->id)->latest('id')->firstOrFail();
    expect($adjMovement->type)->toBe(StockMovementType::Adjustment);
    expect($adjMovement->stock_before)->toBe(10);
    expect($adjMovement->stock_after)->toBe(25);
    expect($adjMovement->quantity_delta)->toBe(15);
    expect($adjMovement->user_id)->toBe($admin->id);

    // 2. Add delta (+5 restock)
    $csvDelta = "product_slug;variant_sku;price_idr;stock_on_hand\nkhimar-nadia;KHM-NADIA-01;165000;5\n";
    $deltaPath = 'catalog-transfers/uploads/delta.csv';
    Storage::disk('local')->put($deltaPath, $csvDelta);

    $tDelta = CatalogTransfer::query()->create([
        'user_id' => $admin->id,
        'type' => CatalogTransferType::ProductImport,
        'format' => 'csv',
        'options' => (new ProductImportOptions(
            mode: ProductImportMode::UpdateOnly,
            stockPolicy: ProductImportStockPolicy::AddDelta,
        ))->toArray(),
        'source_disk' => 'local',
        'source_path' => $deltaPath,
    ]);

    app(ProductImportService::class)->runTransfer($tDelta);

    $variant->refresh();
    expect($variant->stock_on_hand)->toBe(30);

    $restockMovement = StockMovement::query()->where('product_variant_id', $variant->id)->latest('id')->firstOrFail();
    expect($restockMovement->type)->toBe(StockMovementType::Restock);
    expect($restockMovement->quantity_delta)->toBe(5);
});

it('validates security boundaries, rejects bad product groups atomically, and generates an error report XLSX', function (): void {
    Storage::fake('local');

    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $admin->assignRole(SystemRole::CatalogInventory->value);

    // Existing product owning SKU-TAKEN (to test cross-product SKU hijacking protection)
    $existingProd = Product::query()->create([
        'slug' => 'existing-product',
        'name' => ['en' => 'Existing', 'id' => 'Existing'],
    ]);
    ProductVariant::query()->create([
        'product_id' => $existingProd->id,
        'sku' => 'SKU-TAKEN',
        'name' => ['en' => 'Default', 'id' => 'Default'],
        'price' => 100000,
    ]);

    $mixedPath = 'catalog-transfers/uploads/mixed.xlsx';
    app(SpreadsheetWriter::class)->writeSingleSheet(
        absolutePath: Storage::disk('local')->path($mixedPath),
        format: 'xlsx',
        headers: ProductSpreadsheetSchema::headers(),
        rows: [
            // Product 1: Completely valid (with compare_at_price <= price warning)
            buildImportSpreadsheetRow([
                'product_slug' => 'valid-pashmina',
                'name_en' => 'Valid Pashmina',
                'variant_sku' => 'PSH-VALID-01',
                'price_idr' => 120000,
                'compare_at_price_idr' => 100000, // should warn & null out
                'stock_on_hand' => 12,
            ]),
            // Product 2 Row A: looks valid, but Row B has SSRF URL + unknown collection -> whole product 2 must be skipped!
            buildImportSpreadsheetRow([
                'product_slug' => 'broken-abaya',
                'name_en' => 'Broken Abaya',
                'variant_sku' => 'BRK-ABY-01',
                'price_idr' => 300000,
                'stock_on_hand' => 5,
            ]),
            buildImportSpreadsheetRow([
                'product_slug' => 'broken-abaya',
                'name_en' => 'Broken Abaya',
                'collections' => 'non-existent-collection',
                'variant_sku' => 'BRK-ABY-02',
                'price_idr' => 300000,
                'image_path' => 'https://169.254.169.254/latest/meta-data/',
            ]),
            // Product 3: Cross-product SKU hijacking attempt
            buildImportSpreadsheetRow([
                'product_slug' => 'hijack-product',
                'name_en' => 'Hijack Attempt',
                'variant_sku' => 'SKU-TAKEN',
                'price_idr' => 150000,
            ]),
        ],
    );

    $validation = app(ProductImportValidator::class)->validateFile(Storage::disk('local')->path($mixedPath), 'xlsx');
    expect($validation->warnings)->toHaveCount(1);
    expect($validation->validRows)->toBe(1);
    expect($validation->errorRows)->toBe(3); // Both rows of broken-abaya + hijack-product

    $transfer = CatalogTransfer::query()->create([
        'user_id' => $admin->id,
        'type' => CatalogTransferType::ProductImport,
        'format' => 'xlsx',
        'options' => (new ProductImportOptions)->toArray(),
        'source_disk' => 'local',
        'source_path' => $mixedPath,
    ]);

    (new ImportProductsJob($transfer->id))->handle(app(ProductImportService::class));

    $transfer->refresh();
    expect($transfer->status)->toBe(CatalogTransferStatus::CompletedWithErrors);
    expect($transfer->products_created)->toBe(1);
    expect($transfer->variants_created)->toBe(1);
    expect($transfer->failed_rows)->toBe(3);
    expect($transfer->error_report_path)->not->toBeNull();
    expect(Storage::disk('local')->exists((string) $transfer->error_report_path))->toBeTrue();

    // Valid product saved with compare_at_price nulled; broken & hijack products never created!
    $savedValid = Product::query()->where('slug', 'valid-pashmina')->first();
    expect($savedValid)->not->toBeNull();
    expect($savedValid->variants()->first()?->compare_at_price)->toBeNull();
    expect(Product::query()->where('slug', 'broken-abaya')->exists())->toBeFalse();
    expect(Product::query()->where('slug', 'hijack-product')->exists())->toBeFalse();

    // Database notification sent to importing admin
    expect($admin->notifications()->count())->toBe(1);
});

it('enforces RBAC on import page and blocks stock overwrite without inventory.adjust permission', function (): void {
    Storage::fake('local');

    // Custom role with products.import ONLY (no inventory.adjust)
    $importOnlyRole = Role::query()->create([
        'name' => 'catalog_importer_no_stock',
        'display_name' => 'Catalog Importer Only',
        'guard_name' => 'web',
    ]);
    $importOnlyRole->syncPermissions([
        PermissionName::PanelAccess->value,
        PermissionName::ProductsView->value,
        PermissionName::ProductsImport->value,
    ]);

    $limitedUser = User::factory()->create(['role' => UserRole::Admin]);
    $limitedUser->assignRole($importOnlyRole);

    $csUser = User::factory()->create(['role' => UserRole::Admin]);
    $csUser->assignRole(SystemRole::CustomerSupport->value);

    // CustomerSupport cannot access ImportProducts page (403)
    $this->actingAs($csUser);
    Livewire::test(ImportProducts::class)->assertForbidden();

    // Limited user attempting overwrite_with_audit directly via service gets AuthorizationException
    $transfer = CatalogTransfer::query()->create([
        'user_id' => $limitedUser->id,
        'type' => CatalogTransferType::ProductImport,
        'format' => 'csv',
        'options' => (new ProductImportOptions(
            stockPolicy: ProductImportStockPolicy::OverwriteWithAudit,
        ))->toArray(),
        'source_disk' => 'local',
        'source_path' => 'catalog-transfers/uploads/unused.csv',
    ]);

    expect(fn () => app(ProductImportService::class)->runTransfer($transfer))
        ->toThrow(AuthorizationException::class);

    // Limited user CAN run dry-run & execute import via Livewire wizard with safe ignore_existing policy
    $this->actingAs($limitedUser);

    $csvContent = "product_slug,name_en,variant_sku,price_idr,stock_on_hand\nwizard-scarf,Wizard Scarf,WIZ-SCF-01,99000,7\n";
    $fakeUpload = UploadedFile::fake()->createWithContent('wizard.csv', $csvContent);

    Livewire::test(ImportProducts::class)
        ->set('upload', $fakeUpload)
        ->set('mode', ProductImportMode::Upsert->value)
        ->set('stockPolicy', ProductImportStockPolicy::IgnoreExisting->value)
        ->call('runDryRun')
        ->assertSet('previewSummary.valid_rows', 1)
        ->assertSet('previewSummary.error_rows', 0)
        ->call('executeImport')
        ->assertHasNoErrors();

    expect(Product::query()->where('slug', 'wizard-scarf')->exists())->toBeTrue();
    expect(ProductVariant::query()->where('sku', 'WIZ-SCF-01')->first()?->stock_on_hand)->toBe(7);
});

it('auto-converts plain text descriptions into clean HTML while preserving existing HTML on import', function (): void {
    Storage::fake('local');

    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $admin->assignRole(SystemRole::CatalogInventory->value);

    $path = 'catalog-transfers/uploads/descriptions.xlsx';
    app(SpreadsheetWriter::class)->writeSingleSheet(
        absolutePath: Storage::disk('local')->path($path),
        format: 'xlsx',
        headers: ProductSpreadsheetSchema::headers(),
        rows: [
            buildImportSpreadsheetRow([
                'product_slug' => 'plain-desc-abaya',
                'name_en' => 'Plain Desc Abaya',
                'description_en' => "Soft & breathable fabric.\n\n- Free pashmina\n- Busui friendly",
                'description_id' => "Bahan lembut & adem.\nJahitan rapi.",
                'variant_sku' => 'PLN-ABY-01',
                'price_idr' => 320000,
            ]),
            buildImportSpreadsheetRow([
                'product_slug' => 'html-desc-abaya',
                'name_en' => 'HTML Desc Abaya',
                'description_en' => '<p><strong>Premium</strong> silk abaya</p>',
                'variant_sku' => 'HTM-ABY-01',
                'price_idr' => 420000,
            ]),
        ],
    );

    $transfer = CatalogTransfer::query()->create([
        'user_id' => $admin->id,
        'type' => CatalogTransferType::ProductImport,
        'format' => 'xlsx',
        'options' => (new ProductImportOptions)->toArray(),
        'source_disk' => 'local',
        'source_path' => $path,
    ]);

    app(ProductImportService::class)->runTransfer($transfer);

    $plainProd = Product::query()->where('slug', 'plain-desc-abaya')->firstOrFail();
    expect($plainProd->getTranslation('description', 'en', false))
        ->toBe('<p>Soft &amp; breathable fabric.</p><ul><li>Free pashmina</li><li>Busui friendly</li></ul>');
    expect($plainProd->getTranslation('description', 'id', false))
        ->toBe('<p>Bahan lembut &amp; adem.<br>Jahitan rapi.</p>');

    $htmlProd = Product::query()->where('slug', 'html-desc-abaya')->firstOrFail();
    expect($htmlProd->getTranslation('description', 'en', false))
        ->toBe('<p><strong>Premium</strong> silk abaya</p>');
});
