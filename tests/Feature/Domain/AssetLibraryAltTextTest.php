<?php

use App\Enums\UserRole;
use App\Filament\Resources\Assets\Pages\EditAsset;
use App\Models\Asset;
use App\Models\User;
use App\Services\Media\AssetLibraryService;
use Database\Seeders\RbacSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    Storage::fake('public');
});

test('editing an asset hydrates and persists bilingual alt text', function (): void {
    $this->seed(RbacSeeder::class);

    $asset = app(AssetLibraryService::class)->storeUpload(
        file: UploadedFile::fake()->image('hero.jpg', 1200, 800),
        disk: 'public',
        name: 'Hero',
        altText: ['id' => 'Hero Ramadhan', 'en' => 'Ramadhan Hero'],
    );

    $admin = User::factory()->create(['role' => UserRole::Admin]);

    Livewire::actingAs($admin, 'web')
        ->test(EditAsset::class, ['record' => $asset->getRouteKey()])
        ->assertFormSet([
            'alt_text.id' => 'Hero Ramadhan',
            'alt_text.en' => 'Ramadhan Hero',
        ])
        ->fillForm([
            'alt_text.id' => 'Hero Lebaran',
            'alt_text.en' => 'Eid Hero',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $asset->refresh();

    expect($asset->getTranslation('alt_text', 'id'))->toBe('Hero Lebaran')
        ->and($asset->getTranslation('alt_text', 'en'))->toBe('Eid Hero');
});

test('editing an asset without changing alt text keeps existing translations', function (): void {
    $this->seed(RbacSeeder::class);

    $asset = Asset::factory()->create([
        'disk' => 'public',
        'alt_text' => ['id' => 'Aset Lama', 'en' => 'Old Asset'],
    ]);

    $admin = User::factory()->create(['role' => UserRole::Admin]);

    Livewire::actingAs($admin, 'web')
        ->test(EditAsset::class, ['record' => $asset->getRouteKey()])
        ->fillForm(['name' => 'Nama Baru'])
        ->call('save')
        ->assertHasNoFormErrors();

    $asset->refresh();

    expect($asset->name)->toBe('Nama Baru')
        ->and($asset->getTranslation('alt_text', 'id'))->toBe('Aset Lama')
        ->and($asset->getTranslation('alt_text', 'en'))->toBe('Old Asset');
});
