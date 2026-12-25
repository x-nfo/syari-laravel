<?php

use App\Enums\UserRole;
use App\Filament\Resources\ColorSwatches\Pages\CreateColorSwatch;
use App\Filament\Resources\ColorSwatches\Pages\ListColorSwatches;
use App\Filament\Resources\ColorSwatches\Schemas\ColorSwatchForm;
use App\Models\ColorSwatch;
use App\Models\User;
use Livewire\Livewire;

test('uniqueCode appends incrementing suffix when slug already exists', function (): void {
    ColorSwatch::query()->create([
        'name' => 'Dusty Pink Test',
        'code' => 'dusty-pink-test',
        'colors' => ['#D8A7B1'],
    ]);

    expect(ColorSwatchForm::uniqueCode('Dusty Pink Test'))->toBe('dusty-pink-test-2');

    $second = ColorSwatch::query()->create([
        'name' => 'Dusty Pink Test',
        'code' => 'dusty-pink-test-2',
        'colors' => ['#C98E9A'],
    ]);

    expect(ColorSwatchForm::uniqueCode('Dusty Pink Test'))->toBe('dusty-pink-test-3')
        ->and(ColorSwatchForm::uniqueCode('Dusty Pink Test', $second->id))->toBe('dusty-pink-test-2');
});

test('color swatch form allows duplicate name with auto-suffixed unique code', function (): void {
    ColorSwatch::query()->create([
        'name' => 'Dusty Pink Shade',
        'code' => 'dusty-pink-shade',
        'colors' => ['#D8A7B1'],
    ]);

    $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));

    Livewire::test(CreateColorSwatch::class)
        ->fillForm(['name' => 'Dusty Pink Shade'])
        ->assertFormSet([
            'name' => 'Dusty Pink Shade',
            'code' => 'dusty-pink-shade-2',
        ])
        ->fillForm([
            'colors' => [['hex' => '#C98E9A']],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(ColorSwatch::query()->where('name', 'Dusty Pink Shade')->count())->toBe(2)
        ->and(ColorSwatch::query()->where('code', 'dusty-pink-shade-2')->exists())->toBeTrue();
});

test('swatchSelectOptions distinguishes duplicate names with code and hex', function (): void {
    $first = ColorSwatch::query()->create([
        'name' => 'Dusty Pink Batch',
        'code' => 'dusty-pink-batch-a',
        'colors' => ['#D8A7B1'],
        'sort_order' => 1,
    ]);
    $second = ColorSwatch::query()->create([
        'name' => 'Dusty Pink Batch',
        'code' => 'dusty-pink-batch-b',
        'colors' => ['#C98E9A'],
        'sort_order' => 1,
    ]);

    $options = ColorSwatchForm::swatchSelectOptions();

    expect($options[$first->id])->toContain('Dusty Pink Batch')
        ->toContain('dusty-pink-batch-a')
        ->toContain('#D8A7B1')
        ->and($options[$second->id])->toContain('Dusty Pink Batch')
        ->toContain('dusty-pink-batch-b')
        ->toContain('#C98E9A');
});

test('color swatches table filters single and multi color swatches', function (): void {
    $single = ColorSwatch::query()->create([
        'name' => 'Solid Test Mocha',
        'code' => 'solid-test-mocha',
        'colors' => ['#6B4F3F'],
    ]);
    $multi = ColorSwatch::query()->create([
        'name' => 'Dual Test Tone',
        'code' => 'dual-test-tone',
        'colors' => ['#786D75', '#9C8D86'],
    ]);

    $this->actingAs(User::factory()->create(['role' => UserRole::Admin]));

    Livewire::test(ListColorSwatches::class)
        ->filterTable('swatch_type', 'single')
        ->assertCanSeeTableRecords([$single])
        ->assertCanNotSeeTableRecords([$multi])
        ->filterTable('swatch_type', 'multi')
        ->assertCanSeeTableRecords([$multi])
        ->assertCanNotSeeTableRecords([$single]);
});
