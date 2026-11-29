<?php

use App\Enums\UserRole;
use App\Filament\Resources\SizeGuides\Pages\CreateSizeGuide;
use App\Filament\Resources\SizeGuides\Pages\EditSizeGuide;
use App\Models\SizeGuide;
use App\Models\User;
use Livewire\Livewire;

test('size guide measurement dimensions and rows persist when created in filament', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $this->actingAs($admin);

    Livewire::test(CreateSizeGuide::class)
        ->fillForm([
            'name' => 'Gamis Regular Fit',
            'unit_default' => 'cm',
            'measurement_columns' => [
                ['label' => 'Lingkar Dada'],
                ['label' => 'Panjang Badan'],
            ],
            'measurement_rows' => [
                ['Size' => 'M', 'lingkar_dada__Lingkar Dada' => '100', 'panjang_badan__Panjang Badan' => '70'],
                ['Size' => 'L', 'lingkar_dada__Lingkar Dada' => '108', 'panjang_badan__Panjang Badan' => '72'],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $guide = SizeGuide::query()->where('name', 'Gamis Regular Fit')->firstOrFail();

    expect($guide->columns)->toBe(['Size', 'Lingkar Dada', 'Panjang Badan'])
        ->and($guide->rows)->toBe([
            ['Size' => 'M', 'Lingkar Dada' => 100, 'Panjang Badan' => 70],
            ['Size' => 'L', 'Lingkar Dada' => 108, 'Panjang Badan' => 72],
        ]);
});

test('size guide measurement dimensions and rows persist when edited in filament', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $this->actingAs($admin);

    $guide = SizeGuide::query()->create([
        'name' => 'Gamis Regular Fit',
        'unit_default' => 'cm',
        'columns' => ['Size', 'Lingkar Dada'],
        'rows' => [
            ['Size' => 'M', 'Lingkar Dada' => 100],
        ],
    ]);

    Livewire::test(EditSizeGuide::class, ['record' => $guide->getRouteKey()])
        ->fillForm([
            'measurement_columns' => [
                ['label' => 'Lingkar Dada'],
                ['label' => 'Lebar Bahu'],
            ],
            'measurement_rows' => [
                ['Size' => 'M', 'lingkar_dada__Lingkar Dada' => '102', 'lebar_bahu__Lebar Bahu' => '44'],
            ],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $guide->refresh();

    expect($guide->columns)->toBe(['Size', 'Lingkar Dada', 'Lebar Bahu'])
        ->and($guide->rows)->toBe([
            ['Size' => 'M', 'Lingkar Dada' => 102, 'Lebar Bahu' => 44],
        ]);
});
