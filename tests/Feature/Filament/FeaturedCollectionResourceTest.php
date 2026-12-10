<?php

use App\Enums\PermissionName;
use App\Enums\SystemRole;
use App\Enums\UserRole;
use App\Filament\Resources\FeaturedCollections\Pages\CreateFeaturedCollection;
use App\Filament\Resources\FeaturedCollections\Pages\EditFeaturedCollection;
use App\Filament\Resources\FeaturedCollections\Pages\ListFeaturedCollections;
use App\Models\Collection;
use App\Models\FeaturedCollection;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\RbacService;
use Database\Seeders\RbacSeeder;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
});

test('featured collection policy rbac enforces permissions', function (): void {
    $this->seed(RbacSeeder::class);

    $activeCollection = Collection::query()->create([
        'slug' => 'koleksi-aktif',
        'name' => ['id' => 'Koleksi Aktif', 'en' => 'Active Collection'],
        'is_active' => true,
    ]);

    $inactiveCollection = Collection::query()->create([
        'slug' => 'koleksi-nonaktif',
        'name' => ['id' => 'Koleksi Nonaktif', 'en' => 'Inactive Collection'],
        'is_active' => false,
    ]);

    $featured = FeaturedCollection::query()->create([
        'collection_id' => $activeCollection->id,
        'sort_order' => 1,
        'is_active' => true,
    ]);

    $finance = User::factory()->create(['role' => UserRole::Customer]);
    app(RbacService::class)->syncUserRoles($finance, [SystemRole::Finance->value]);

    $this->actingAs($finance);
    $this->get('/admin/featured-collections')->assertForbidden();
    $this->get('/admin/featured-collections/create')->assertForbidden();
    $this->get("/admin/featured-collections/{$featured->id}/edit")->assertForbidden();

    $viewerRole = Role::query()->create([
        'name' => 'Featured Collection Viewer',
        'guard_name' => 'web',
    ]);
    $viewerRole->syncPermissions(
        Permission::query()
            ->whereIn('name', [PermissionName::PanelAccess->value, PermissionName::FeaturedCollectionsView->value])
            ->get(),
    );

    $viewer = User::factory()->create(['role' => UserRole::Customer]);
    app(RbacService::class)->syncUserRoles($viewer, ['Featured Collection Viewer']);

    $this->actingAs($viewer);
    $this->get('/admin/featured-collections')->assertOk();
    $this->get('/admin/featured-collections/create')->assertForbidden();
    $this->get("/admin/featured-collections/{$featured->id}/edit")->assertForbidden();

    Livewire::test(ListFeaturedCollections::class)
        ->assertCanSeeTableRecords([$featured])
        ->assertTableActionHidden('edit', $featured)
        ->assertTableActionHidden('delete', $featured);

    $contentStaff = User::factory()->create(['role' => UserRole::Customer]);
    app(RbacService::class)->syncUserRoles($contentStaff, [SystemRole::ContentMarketing->value]);

    $this->actingAs($contentStaff);
    $this->get('/admin/featured-collections')->assertOk();
    $this->get('/admin/featured-collections/create')->assertOk();
    $this->get("/admin/featured-collections/{$featured->id}/edit")->assertOk();

    Livewire::test(ListFeaturedCollections::class)
        ->assertCanSeeTableRecords([$featured])
        ->assertTableActionVisible('edit', $featured)
        ->assertTableActionVisible('delete', $featured);

    // Duplicate collection_id is rejected
    Livewire::test(CreateFeaturedCollection::class)
        ->fillForm([
            'collection_id' => $activeCollection->id,
            'sort_order' => 2,
            'is_active' => true,
        ])
        ->call('create')
        ->assertHasFormErrors(['collection_id' => 'unique']);

    // Can create for another collection
    Livewire::test(CreateFeaturedCollection::class)
        ->fillForm([
            'collection_id' => $inactiveCollection->id,
            'sort_order' => 2,
            'is_active' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $created = FeaturedCollection::query()->where('collection_id', $inactiveCollection->id)->firstOrFail();

    // Can edit sort_order and is_active
    Livewire::test(EditFeaturedCollection::class, ['record' => $created->getRouteKey()])
        ->fillForm([
            'collection_id' => $inactiveCollection->id,
            'sort_order' => 5,
            'is_active' => false,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($created->fresh())
        ->sort_order->toBe(5)
        ->is_active->toBeFalse();
});
