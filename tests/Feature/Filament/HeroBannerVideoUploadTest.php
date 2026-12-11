<?php

use App\Enums\SystemRole;
use App\Enums\UserRole;
use App\Filament\Resources\HeroBanners\Pages\CreateHeroBanner;
use App\Models\HeroBanner;
use App\Models\User;
use App\Services\RbacService;
use Database\Seeders\RbacSeeder;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\GenerateSignedUploadUrl;
use Livewire\Livewire;

beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
});

test('livewire temporary upload endpoint accepts 20MB hero video and rejects over 50MB', function (): void {
    $this->seed(RbacSeeder::class);

    $admin = User::factory()->create(['role' => UserRole::Admin]);
    app(RbacService::class)->syncUserRoles($admin, [SystemRole::ContentMarketing->value]);
    $this->actingAs($admin);

    Storage::fake('tmp-for-tests');

    $uploadUrl = app(GenerateSignedUploadUrl::class)->forLocal();

    $validVideo = UploadedFile::fake()->create('hero.mp4', 20480, 'video/mp4');

    $this->postJson($uploadUrl, [
        'files' => [$validVideo],
    ])
        ->assertOk()
        ->assertJsonStructure(['paths']);

    $oversizedVideo = UploadedFile::fake()->create('hero-too-big.mp4', 51201, 'video/mp4');

    $this->postJson($uploadUrl, [
        'files' => [$oversizedVideo],
    ])->assertStatus(422);
});

test('admin can upload 20MB mp4 hero video in filament hero banner form', function (): void {
    $this->seed(RbacSeeder::class);

    $admin = User::factory()->create(['role' => UserRole::Admin]);
    app(RbacService::class)->syncUserRoles($admin, [SystemRole::ContentMarketing->value]);
    $this->actingAs($admin);

    Storage::fake('public');

    $video = UploadedFile::fake()->create('hero.mp4', 20480, 'video/mp4');

    Livewire::test(CreateHeroBanner::class)
        ->fillForm([
            'headline' => 'Koleksi Ramadhan',
            'video_asset_id_use_upload' => true,
            'video_url' => $video,
            'is_active' => true,
            'sort_order' => 1,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $banner = HeroBanner::query()->where('headline', 'Koleksi Ramadhan')->firstOrFail();

    expect($banner->video_url)
        ->toStartWith('banners/hero-video/')
        ->toEndWith('.mp4');

    Storage::disk('public')->assertExists($banner->video_url);
});
