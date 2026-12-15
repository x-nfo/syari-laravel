<?php

use App\Enums\UserRole;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\ProductVariantSyncService;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

test('admin can bulk update compare_at_price only via applyBulk and save without altering price or stock', function (): void {
    $product = Product::query()->create([
        'slug' => 'gamis-livewire-bulk',
        'name' => ['en' => 'Livewire Bulk Gamis', 'id' => 'Gamis Livewire Bulk'],
    ]);

    $options = [
        ['name' => 'Size', 'display_type' => 'pill', 'values' => ['S', 'M']],
    ];

    $sync = app(ProductVariantSyncService::class);
    $sync->syncToDatabase($product, [
        'has_variants' => true,
        'variant_options' => $options,
        'variant_rows' => [
            [
                'combination_key' => 'size:s',
                'label' => 'S',
                'option_pairs' => [['group_code' => 'size', 'group_name' => 'Size', 'value_code' => 's', 'value_name' => 'S']],
                'sku' => 'LW-BULK-S',
                'price' => 250000,
                'compare_at_price' => null,
                'stock_on_hand' => 14,
            ],
            [
                'combination_key' => 'size:m',
                'label' => 'M',
                'option_pairs' => [['group_code' => 'size', 'group_name' => 'Size', 'value_code' => 'm', 'value_name' => 'M']],
                'sku' => 'LW-BULK-M',
                'price' => 280000,
                'compare_at_price' => 310000,
                'stock_on_hand' => 6,
            ],
        ],
    ]);

    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $movementCountBefore = StockMovement::query()->count();

    $this->actingAs($admin);

    Livewire::test(EditProduct::class, ['record' => $product->id])
        ->fillForm([
            'bulk_compare_at_price' => 350000,
        ])
        ->callAction(TestAction::make('applyBulk')->schemaComponent(true, 'form'))
        ->assertHasNoFormErrors()
        ->assertFormSet([
            'bulk_price' => null,
            'bulk_compare_at_price' => null,
            'bulk_stock' => null,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $variants = $product->variants()->orderBy('sku')->get()->keyBy('sku');
    expect($variants['LW-BULK-S']->price)->toBe(250000)
        ->and($variants['LW-BULK-S']->compare_at_price)->toBe(350000)
        ->and($variants['LW-BULK-S']->stock_on_hand)->toBe(14)
        ->and($variants['LW-BULK-M']->price)->toBe(280000)
        ->and($variants['LW-BULK-M']->compare_at_price)->toBe(350000)
        ->and($variants['LW-BULK-M']->stock_on_hand)->toBe(6)
        ->and(StockMovement::query()->count())->toBe($movementCountBefore);
});

test('admin filling bulk_compare_at_price and saving directly persists compare_at_price without altering price or stock', function (): void {
    $product = Product::query()->create([
        'slug' => 'gamis-direct-save-bulk',
        'name' => ['en' => 'Direct Save Bulk Gamis', 'id' => 'Gamis Direct Save Bulk'],
    ]);

    $options = [
        ['name' => 'Size', 'display_type' => 'pill', 'values' => ['S', 'M']],
    ];

    $sync = app(ProductVariantSyncService::class);
    $sync->syncToDatabase($product, [
        'has_variants' => true,
        'variant_options' => $options,
        'variant_rows' => [
            [
                'combination_key' => 'size:s',
                'label' => 'S',
                'option_pairs' => [['group_code' => 'size', 'group_name' => 'Size', 'value_code' => 's', 'value_name' => 'S']],
                'sku' => 'DS-BULK-S',
                'price' => 210000,
                'compare_at_price' => null,
                'stock_on_hand' => 9,
            ],
            [
                'combination_key' => 'size:m',
                'label' => 'M',
                'option_pairs' => [['group_code' => 'size', 'group_name' => 'Size', 'value_code' => 'm', 'value_name' => 'M']],
                'sku' => 'DS-BULK-M',
                'price' => 230000,
                'compare_at_price' => null,
                'stock_on_hand' => 4,
            ],
        ],
    ]);

    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $movementCountBefore = StockMovement::query()->count();

    $this->actingAs($admin);

    Livewire::test(EditProduct::class, ['record' => $product->id])
        ->fillForm([
            'bulk_compare_at_price' => 299000,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $variants = $product->variants()->orderBy('sku')->get()->keyBy('sku');
    expect($variants['DS-BULK-S']->price)->toBe(210000)
        ->and($variants['DS-BULK-S']->compare_at_price)->toBe(299000)
        ->and($variants['DS-BULK-S']->stock_on_hand)->toBe(9)
        ->and($variants['DS-BULK-M']->price)->toBe(230000)
        ->and($variants['DS-BULK-M']->compare_at_price)->toBe(299000)
        ->and($variants['DS-BULK-M']->stock_on_hand)->toBe(4)
        ->and(StockMovement::query()->count())->toBe($movementCountBefore);
});
