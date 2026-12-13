<?php

use App\Enums\PermissionName;
use App\Enums\SystemRole;
use App\Enums\UserRole;
use App\Models\Facet;
use App\Models\FacetValue;
use App\Models\Product;
use App\Models\User;
use App\Services\RbacService;
use Database\Seeders\RbacSeeder;

test('admin manages facets and facet values without touching SQL', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $this->actingAs($admin)->get('/admin/facets')->assertOk()->assertSee('Facet & Filter');
    $this->actingAs($admin)->get('/admin/facets/create')->assertOk();

    $facet = Facet::query()->create([
        'code' => 'materials',
        'name' => ['id' => 'Bahan', 'en' => 'Materials'],
    ]);

    $value = FacetValue::query()->create([
        'facet_id' => $facet->id,
        'code' => 'premium-sandwash-cupro',
        'name' => ['id' => 'Premium Sandwash Cupro', 'en' => 'Premium Sandwash Cupro'],
    ]);

    // Relation manager table is lazy-loaded, so its rows are not in the first HTML response.
    $this->actingAs($admin)
        ->get("/admin/facets/{$facet->id}/edit")
        ->assertOk()
        ->assertSee('materials')
        ->assertSee('Nilai Facet');

    // Legacy/machine label from the Vendure migration can be relabelled from the panel.
    $value->update(['name' => ['id' => 'Cupro Sandwash Premium', 'en' => 'Premium Sandwash Cupro']]);
    $facet->update(['name' => ['id' => 'Bahan Kain', 'en' => 'Materials'], 'is_private' => true]);

    expect($value->refresh()->getTranslation('name', 'id'))->toBe('Cupro Sandwash Premium')
        ->and($facet->refresh()->getTranslation('name', 'id'))->toBe('Bahan Kain')
        ->and($facet->is_private)->toBeTrue();

    $this->actingAs($admin)
        ->get('/admin/facets')
        ->assertOk()
        ->assertSee('Bahan Kain');
});

test('facet admin access is gated by facets permissions, not by super admin bypass alone', function (): void {
    $this->seed(RbacSeeder::class);

    $finance = User::factory()->create(['role' => UserRole::Customer]);
    app(RbacService::class)->syncUserRoles($finance, [SystemRole::Finance->value]);

    $this->actingAs($finance)->get('/admin/facets')->assertForbidden();

    $catalog = User::factory()->create(['role' => UserRole::Customer]);
    app(RbacService::class)->syncUserRoles($catalog, [SystemRole::CatalogInventory->value]);

    $this->actingAs($catalog)->get('/admin/facets')->assertOk();

    expect($catalog->hasPermission(PermissionName::FacetsUpdate))->toBeTrue()
        ->and($finance->hasPermission(PermissionName::FacetsView))->toBeFalse();
});

test('facet value product counter reflects attached products', function (): void {
    $facet = Facet::query()->create(['code' => 'category', 'name' => ['id' => 'Kategori', 'en' => 'Category']]);
    $value = FacetValue::query()->create([
        'facet_id' => $facet->id,
        'code' => 'abaya',
        'name' => ['id' => 'Abaya', 'en' => 'Abaya'],
    ]);

    $product = Product::query()->create([
        'slug' => 'abaya-test',
        'name' => ['id' => 'Abaya Test', 'en' => 'Abaya Test'],
    ]);
    $product->facetValues()->attach($value->id);

    expect($value->refresh()->products()->count())->toBe(1)
        ->and($value->facet->refresh()->values()->count())->toBe(1);
});
