<?php

use App\Enums\UserRole;
use App\Models\Collection;
use App\Models\PopupBanner;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;

test('popup banner follows storefront scope, checkout exclusions, deterministic priority, and scheduling rules', function (): void {
    $collection = Collection::query()->create([
        'slug' => 'gamis-popup-test',
        'name' => ['id' => 'Gamis Popup', 'en' => 'Popup Dresses'],
        'is_active' => true,
    ]);

    $product = Product::query()->create([
        'slug' => 'abaya-popup-test',
        'name' => ['id' => 'Abaya Popup', 'en' => 'Popup Abaya'],
        'is_enabled' => true,
    ]);
    $product->collections()->attach($collection->id);

    $variant = ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'POP-001',
        'name' => ['id' => 'M', 'en' => 'M'],
        'price' => 350000,
        'stock_on_hand' => 10,
    ]);

    // Lower priority popup (sort_order = 10)
    PopupBanner::query()->create([
        'title' => 'Popup Sekunder',
        'image_url' => 'banners/popup/secondary.jpg',
        'frequency' => 'once_per_day',
        'delay' => 5,
        'show_on_pages' => 'all_storefront',
        'sort_order' => 10,
        'is_active' => true,
    ]);

    // Higher priority popup (sort_order = 1) with lowercase coupon_code -> normalized to UPPERCASE
    $primaryPopup = PopupBanner::query()->create([
        'title' => 'Diskon Member Baru',
        'description' => 'Gunakan kode di bawah saat checkout.',
        'image_url' => 'banners/popup/welcome-member.jpg',
        'link_url' => '/collections/all',
        'cta_text' => 'Belanja Sekarang',
        'coupon_code' => ' welcome15 ',
        'frequency' => 'once_per_session',
        'delay' => 4,
        'show_on_pages' => 'all_storefront',
        'sort_order' => 1,
        'start_date' => now()->subHour(),
        'end_date' => now()->addDay(),
        'is_active' => true,
    ]);

    expect($primaryPopup->coupon_code)->toBe('WELCOME15');

    // Shown on Home, Collection, and Product Detail
    $this->get('/id')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('activePopupBanner.id', $primaryPopup->id)
            ->where('activePopupBanner.coupon_code', 'WELCOME15')
            ->where('activePopupBanner.cta_text', 'Belanja Sekarang')
            ->where('activePopupBanner.delay', 4));

    $this->get('/id/collections/gamis-popup-test')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('activePopupBanner.id', $primaryPopup->id));

    $this->get('/id/products/abaya-popup-test')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('activePopupBanner.id', $primaryPopup->id));

    // MUST be excluded on Cart, Checkout, Account, and Under Construction
    $user = User::factory()->create();
    $this->actingAs($user)->post('/api/cart/items', ['variant_id' => $variant->id, 'quantity' => 1])->assertRedirect();

    $this->actingAs($user)
        ->get('/id/cart')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('activePopupBanner', null));

    $this->actingAs($user)
        ->get('/id/checkout')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('activePopupBanner', null));

    $this->actingAs($user)
        ->get('/id/account')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('activePopupBanner', null));

    $this->get('/id/under-construction')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('activePopupBanner', null));

    // Switching primary popup to home_only hides it on Collection/Product (falls back to secondary all_storefront popup)
    $primaryPopup->update(['show_on_pages' => 'home_only']);

    $this->get('/id')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('activePopupBanner.id', $primaryPopup->id));

    $this->get('/id/products/abaya-popup-test')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('activePopupBanner.title', 'Popup Sekunder'));

    // Expired popups are never surfaced
    PopupBanner::query()->update(['end_date' => now()->subMinute()]);

    $this->get('/id')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('activePopupBanner', null));

    // Filament admin pages render cleanly
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $this->actingAs($admin)->get('/admin/popup-banners')->assertOk()->assertSee('Diskon Member Baru');
    $this->actingAs($admin)->get('/admin/popup-banners/create')->assertOk();
    $this->actingAs($admin)->get("/admin/popup-banners/{$primaryPopup->id}/edit")->assertOk();
});
