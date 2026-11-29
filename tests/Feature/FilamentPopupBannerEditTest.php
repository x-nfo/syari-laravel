<?php

use App\Enums\UserRole;
use App\Filament\Resources\PopupBanners\Pages\EditPopupBanner;
use App\Models\PopupBanner;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
});

test('editing a popup banner with an external image url keeps the image instead of failing', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $imageUrl = 'https://media.karimasyari.com/preview/17/promo-payday__preview.webp';

    $banner = PopupBanner::query()->create([
        'title' => 'Promo Lama',
        'image_url' => $imageUrl,
        'is_active' => true,
    ]);

    $this->actingAs($admin);

    Livewire::test(EditPopupBanner::class, ['record' => $banner->getRouteKey()])
        ->fillForm(['title' => 'Pay Day Sale'])
        ->call('save')
        ->assertHasNoFormErrors();

    $banner->refresh();

    expect($banner->title)->toBe('Pay Day Sale')
        ->and($banner->image_url)->toBe($imageUrl);
});
