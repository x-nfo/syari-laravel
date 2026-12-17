<?php

use App\Enums\SystemRole;
use App\Enums\UserRole;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Filament\Resources\Customers\RelationManagers\WishlistItemsRelationManager;
use App\Filament\Resources\Wishlists\Pages\ListWishlists;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Models\WishlistItem;
use App\Services\RbacService;
use Database\Seeders\RbacSeeder;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
});

test('wishlist resource enforces customers.view permission and stays read-only even for super admin', function (): void {
    $this->seed(RbacSeeder::class);

    $buyer = User::factory()->create([
        'role' => UserRole::Customer,
        'name' => 'Aisyah Putri',
        'email' => 'aisyah@example.com',
    ]);

    $product = Product::query()->create([
        'slug' => 'gamis-safa',
        'name' => ['id' => 'Gamis Safa', 'en' => 'Safa Dress'],
    ]);

    $variant = ProductVariant::query()->create([
        'product_id' => $product->id,
        'sku' => 'KRM-SAFA-M',
        'name' => ['id' => 'Hitam / M', 'en' => 'Black / M'],
        'price' => 350000,
        'stock_on_hand' => 0,
        'track_inventory' => true,
        'low_stock_threshold' => 5,
    ]);

    $wishlistItem = WishlistItem::query()->create([
        'user_id' => $buyer->id,
        'product_variant_id' => $variant->id,
    ]);

    $finance = User::factory()->create(['role' => UserRole::Customer]);
    app(RbacService::class)->syncUserRoles($finance, [SystemRole::Finance->value]);

    $this->actingAs($finance);
    $this->get('/admin/wishlists')->assertForbidden();

    $cs = User::factory()->create(['role' => UserRole::Customer]);
    app(RbacService::class)->syncUserRoles($cs, [SystemRole::CustomerSupport->value]);

    $this->actingAs($cs);
    $this->get('/admin/wishlists')->assertOk();

    Livewire::test(ListWishlists::class)
        ->assertCanSeeTableRecords([$wishlistItem]);

    $superAdmin = User::factory()->create(['role' => UserRole::Admin]);
    app(RbacService::class)->syncUserRoles($superAdmin, [SystemRole::SuperAdmin->value]);

    expect(Gate::forUser($superAdmin)->allows('viewAny', WishlistItem::class))->toBeTrue()
        ->and(Gate::forUser($superAdmin)->allows('create', WishlistItem::class))->toBeFalse()
        ->and(Gate::forUser($superAdmin)->allows('update', $wishlistItem))->toBeFalse()
        ->and(Gate::forUser($superAdmin)->allows('delete', $wishlistItem))->toBeFalse();
});

test('wishlist table filters by stock status and handles soft-deleted variants safely', function (): void {
    $this->seed(RbacSeeder::class);

    $manager = User::factory()->create(['role' => UserRole::Customer]);
    app(RbacService::class)->syncUserRoles($manager, [SystemRole::StoreManager->value]);

    $buyer = User::factory()->create([
        'role' => UserRole::Customer,
        'name' => 'Fatimah Zahra',
        'email' => 'fatimah@example.com',
    ]);

    $productA = Product::query()->create([
        'slug' => 'khimar-noura',
        'name' => ['id' => 'Khimar Noura', 'en' => 'Noura Khimar'],
    ]);
    $outOfStockVariant = ProductVariant::query()->create([
        'product_id' => $productA->id,
        'sku' => 'KRM-NOURA-01',
        'name' => ['id' => 'Mocca', 'en' => 'Mocca'],
        'price' => 225000,
        'stock_on_hand' => 0,
        'track_inventory' => true,
    ]);

    $productB = Product::query()->create([
        'slug' => 'abaya-layla',
        'name' => ['id' => 'Abaya Layla', 'en' => 'Layla Abaya'],
    ]);
    $inStockVariant = ProductVariant::query()->create([
        'product_id' => $productB->id,
        'sku' => 'KRM-LAYLA-01',
        'name' => ['id' => 'Olive', 'en' => 'Olive'],
        'price' => 450000,
        'stock_on_hand' => 15,
        'track_inventory' => true,
    ]);

    $outItem = WishlistItem::query()->create([
        'user_id' => $buyer->id,
        'product_variant_id' => $outOfStockVariant->id,
    ]);
    $inItem = WishlistItem::query()->create([
        'user_id' => $buyer->id,
        'product_variant_id' => $inStockVariant->id,
    ]);

    $this->actingAs($manager);

    Livewire::test(ListWishlists::class)
        ->assertCanSeeTableRecords([$outItem, $inItem])
        ->filterTable('stock_status', 'out_of_stock')
        ->assertCanSeeTableRecords([$outItem])
        ->assertCanNotSeeTableRecords([$inItem])
        ->resetTableFilters()
        ->filterTable('product_id', $productB->id)
        ->assertCanSeeTableRecords([$inItem])
        ->assertCanNotSeeTableRecords([$outItem]);

    // Soft-delete variant & product and ensure table + customer relation manager still render without error
    $outOfStockVariant->delete();
    $productA->delete();

    Livewire::test(ListWishlists::class)
        ->assertCanSeeTableRecords([$outItem, $inItem])
        ->assertSee('Dihapus');

    $customerRecord = Customer::query()->findOrFail($buyer->id);

    Livewire::test(ListCustomers::class)
        ->assertCanSeeTableRecords([$customerRecord]);

    Livewire::test(WishlistItemsRelationManager::class, [
        'ownerRecord' => $customerRecord,
        'pageClass' => ViewCustomer::class,
    ])->assertCanSeeTableRecords([$outItem, $inItem]);
});
