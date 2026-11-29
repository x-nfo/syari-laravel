<?php

use App\Enums\CatalogTransferStatus;
use App\Enums\CatalogTransferType;
use App\Enums\SystemRole;
use App\Enums\UserRole;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Jobs\ExportProductsJob;
use App\Models\CatalogTransfer;
use App\Models\Collection;
use App\Models\ColorSwatch;
use App\Models\Facet;
use App\Models\FacetValue;
use App\Models\OptionGroup;
use App\Models\OptionValue;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Catalog\ProductExportService;
use App\Services\Catalog\SpreadsheetReader;
use App\Services\RbacService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    app(RbacService::class)->sync();
    Filament::setCurrentPanel('admin');
});

function createSampleCatalogForExport(): array
{
    $collection = Collection::query()->create([
        'slug' => 'abaya-ramadan',
        'name' => ['en' => 'Ramadan Abaya', 'id' => 'Abaya Ramadan'],
        'is_active' => true,
    ]);

    $swatch = ColorSwatch::query()->create([
        'name' => 'Jet Black',
        'code' => 'jet-black',
        'hex' => '#111111',
        'colors' => ['#111111'],
    ]);

    $facet = Facet::query()->create([
        'code' => 'material',
        'name' => ['en' => 'Material', 'id' => 'Bahan'],
    ]);
    $facetVal = FacetValue::query()->create([
        'facet_id' => $facet->id,
        'code' => 'silk',
        'name' => ['en' => 'Silk', 'id' => 'Sutra'],
    ]);

    $product = Product::query()->create([
        'slug' => 'abaya-medina',
        'name' => ['en' => 'Medina Silk Abaya', 'id' => 'Abaya Sutra Medina'],
        'description' => ['en' => '<p>Flowy silk</p>', 'id' => '<p>Sutra jatuh</p>'],
        'weight' => 450,
        'length' => 30,
        'width' => 20,
        'height' => 5,
        'is_enabled' => true,
        'is_featured' => true,
        'image_path' => 'products/medina.jpg',
        'gallery_paths' => ['products/gallery/1.jpg', 'products/gallery/2.jpg'],
    ]);
    $product->collections()->attach($collection->id);
    $product->facetValues()->attach($facetVal->id);

    $colorGroup = OptionGroup::query()->create([
        'product_id' => $product->id,
        'code' => 'color',
        'name' => ['en' => 'Color', 'id' => 'Warna'],
        'display_type' => 'color_swatch',
    ]);
    $sizeGroup = OptionGroup::query()->create([
        'product_id' => $product->id,
        'code' => 'size',
        'name' => ['en' => 'Size', 'id' => 'Ukuran'],
        'display_type' => 'pill',
    ]);

    $blackVal = OptionValue::query()->create([
        'option_group_id' => $colorGroup->id,
        'code' => 'jet-black',
        'name' => ['en' => 'Jet Black', 'id' => 'Hitam Pekat'],
        'color_swatch_id' => $swatch->id,
        'color_hex' => '#111111',
        'color_hexes' => ['#111111'],
    ]);
    $sizeM = OptionValue::query()->create([
        'option_group_id' => $sizeGroup->id,
        'code' => 'm',
        'name' => ['en' => 'M', 'id' => 'M'],
    ]);
    $sizeL = OptionValue::query()->create([
        'option_group_id' => $sizeGroup->id,
        'code' => 'l',
        'name' => ['en' => 'L', 'id' => 'L'],
    ]);

    $varM = ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'ABY-MED-BLK-M',
        'name' => ['en' => 'Jet Black / M', 'id' => 'Hitam / M'],
        'price' => 485000,
        'compare_at_price' => 550000,
        'stock_on_hand' => 14,
        'track_inventory' => true,
        'low_stock_threshold' => 5,
        'weight' => 450,
        'is_enabled' => true,
    ]);
    $varM->optionValues()->sync([$blackVal->id, $sizeM->id]);

    $varL = ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'ABY-MED-BLK-L',
        'name' => ['en' => 'Jet Black / L', 'id' => 'Hitam / L'],
        'price' => 495000,
        'compare_at_price' => null,
        'stock_on_hand' => 8,
        'track_inventory' => true,
        'low_stock_threshold' => 3,
        'weight' => 470,
        'is_enabled' => true,
    ]);
    $varL->optionValues()->sync([$blackVal->id, $sizeL->id]);

    return compact('collection', 'swatch', 'facet', 'facetVal', 'product', 'varM', 'varL');
}

it('exports products and variants to XLSX and UTF-8 BOM CSV with formula injection protection', function (): void {
    createSampleCatalogForExport();

    // Add a product whose name starts with a spreadsheet formula character
    $formulaProduct = Product::query()->create([
        'slug' => 'formula-test',
        'name' => ['en' => '=SUM(A1:A5)', 'id' => '+CMD|calc'],
        'weight' => 300,
        'is_enabled' => true,
    ]);
    ProductVariant::query()->create([
        'product_id' => $formulaProduct->id,
        'sku' => 'FORMULA-001',
        'name' => ['en' => '@evil', 'id' => '@evil'],
        'price' => 120000,
        'stock_on_hand' => 5,
    ]);

    $exportService = app(ProductExportService::class);
    $reader = app(SpreadsheetReader::class);

    $xlsxPath = sys_get_temp_dir().'/test-export-'.uniqid('', true).'.xlsx';
    $csvPath = sys_get_temp_dir().'/test-export-'.uniqid('', true).'.csv';

    try {
        $xlsxStats = $exportService->exportToPath($xlsxPath, 'xlsx');
        expect($xlsxStats)->toBe(['products' => 2, 'variants' => 3]);

        $xlsxRows = iterator_to_array($reader->iterateRows($xlsxPath, 'xlsx'));
        expect($xlsxRows)->toHaveCount(3);
        expect($xlsxRows[0]['values']['product_slug'])->toBe('abaya-medina');
        expect($xlsxRows[0]['values']['variant_sku'])->toBe('ABY-MED-BLK-M');
        expect($xlsxRows[0]['values']['collections'])->toBe('abaya-ramadan');
        expect($xlsxRows[0]['values']['facets'])->toBe('material:silk');
        expect($xlsxRows[0]['values']['option1_name'])->toBe('Color');
        expect($xlsxRows[0]['values']['option1_display_type'])->toBe('color_swatch');
        expect($xlsxRows[0]['values']['option1_value'])->toBe('Jet Black');
        expect($xlsxRows[0]['values']['option2_name'])->toBe('Size');
        expect($xlsxRows[0]['values']['option2_value'])->toBe('M');
        expect($xlsxRows[0]['values']['gallery_paths'])->toBe('products/gallery/1.jpg|products/gallery/2.jpg');

        $csvStats = $exportService->exportToPath($csvPath, 'csv');
        expect($csvStats)->toBe(['products' => 2, 'variants' => 3]);

        $rawCsv = file_get_contents($csvPath);
        expect($rawCsv)->toStartWith("\xEF\xBB\xBF");
        expect($rawCsv)->toContain("'=SUM(A1:A5)");
        expect($rawCsv)->toContain("'+CMD|calc");
        expect($rawCsv)->toContain("'@evil");

        // Plain-text description export strips <p>, converts lists & entities cleanly
        $richProd = Product::query()->where('slug', 'abaya-medina')->firstOrFail();
        $richProd->update([
            'description' => [
                'en' => '<p>Flowy &amp; breathable silk.</p><ul><li>Free pashmina</li><li>Busui friendly</li></ul>',
                'id' => '<p>Sutra jatuh &amp; adem.</p><p>Cocok untuk acara resmi.</p>',
            ],
        ]);

        $plainXlsx = sys_get_temp_dir().'/test-export-plain-'.uniqid('', true).'.xlsx';
        try {
            $exportService->exportToPath($plainXlsx, 'xlsx', [
                'product_ids' => [$richProd->id],
                'description_format' => 'plain',
            ]);
            $plainRows = iterator_to_array($reader->iterateRows($plainXlsx, 'xlsx'));
            expect($plainRows[0]['values']['description_en'])
                ->toBe("Flowy & breathable silk.\n\n- Free pashmina\n- Busui friendly");
            expect($plainRows[0]['values']['description_id'])
                ->toBe("Sutra jatuh & adem.\n\nCocok untuk acara resmi.");
        } finally {
            @unlink($plainXlsx);
        }
    } finally {
        @unlink($xlsxPath);
        @unlink($csvPath);
    }
});

it('generates a 3-sheet dynamic XLSX template including live DB references', function (): void {
    createSampleCatalogForExport();

    $templatePath = sys_get_temp_dir().'/test-template-'.uniqid('', true).'.xlsx';

    try {
        app(ProductExportService::class)->exportTemplateToPath($templatePath);

        $reader = new XlsxReader;
        $reader->open($templatePath);
        $sheetNames = [];
        $referenceContents = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            $sheetNames[] = $sheet->getName();
            if ($sheet->getName() === 'Referensi') {
                foreach ($sheet->getRowIterator() as $row) {
                    $referenceContents[] = implode(' | ', array_map('strval', $row->toArray()));
                }
            }
        }
        $reader->close();

        expect($sheetNames)->toBe(['Products', 'Petunjuk', 'Referensi']);
        $joinedRefs = implode("\n", $referenceContents);
        expect($joinedRefs)->toContain('abaya-ramadan');
        expect($joinedRefs)->toContain('Jet Black');
        expect($joinedRefs)->toContain('material:silk');
    } finally {
        @unlink($templatePath);
    }
});

it('runs ExportProductsJob, logs activity, sends database notification, and enforces download RBAC & cleanup', function (): void {
    Storage::fake('local');
    createSampleCatalogForExport();

    $catalogAdmin = User::factory()->create(['role' => UserRole::Admin]);
    $catalogAdmin->assignRole(SystemRole::CatalogInventory->value);

    $otherCatalogAdmin = User::factory()->create(['role' => UserRole::Admin]);
    $otherCatalogAdmin->assignRole(SystemRole::CatalogInventory->value);

    $csUser = User::factory()->create(['role' => UserRole::Admin]);
    $csUser->assignRole(SystemRole::CustomerSupport->value);

    $superAdmin = User::factory()->create(['role' => UserRole::Admin]);
    $superAdmin->assignRole(SystemRole::SuperAdmin->value);

    $transfer = CatalogTransfer::query()->create([
        'user_id' => $catalogAdmin->id,
        'type' => CatalogTransferType::ProductExport,
        'status' => CatalogTransferStatus::Pending,
        'format' => 'xlsx',
        'options' => ['include_disabled_variants' => true],
        'source_disk' => 'local',
    ]);

    (new ExportProductsJob($transfer->id))->handle(app(ProductExportService::class));

    $transfer->refresh();
    expect($transfer->status)->toBe(CatalogTransferStatus::Completed);
    expect($transfer->processed_rows)->toBe(2);
    expect($transfer->result_path)->not->toBeNull();
    expect(Storage::disk('local')->exists((string) $transfer->result_path))->toBeTrue();
    expect($catalogAdmin->notifications()->count())->toBe(1);

    $signedUrl = URL::temporarySignedRoute(
        'admin.catalog-transfers.download',
        now()->addHour(),
        ['transfer' => $transfer->ulid, 'kind' => 'result'],
    );

    // Owner can download
    $this->actingAs($catalogAdmin)->get($signedUrl)->assertOk();

    // Super Admin can download any transfer
    $this->actingAs($superAdmin)->get($signedUrl)->assertOk();

    // Another staff user cannot download someone else's transfer
    $this->actingAs($otherCatalogAdmin)->get($signedUrl)->assertForbidden();

    // CustomerSupport cannot download template or see export action on ListProducts
    $this->actingAs($csUser)->get(route('admin.catalog-transfers.template'))->assertForbidden();
    $this->actingAs($csUser);
    Livewire::test(ListProducts::class)->assertActionHidden('exportProducts');

    // CatalogInventory can download template and see export action
    $this->actingAs($catalogAdmin)->get(route('admin.catalog-transfers.template'))->assertOk();
    Livewire::test(ListProducts::class)->assertActionVisible('exportProducts');

    // Expired cleanup removes file and clears path columns while preserving audit row
    $transfer->update(['expires_at' => now()->subDay()]);
    $this->artisan('karima:cleanup-catalog-transfers --days=7')->assertSuccessful();

    $transfer->refresh();
    expect($transfer->result_path)->toBeNull();
    expect(CatalogTransfer::query()->whereKey($transfer->id)->exists())->toBeTrue();
});
