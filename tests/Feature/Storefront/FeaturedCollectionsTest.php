<?php

use App\Models\Collection;
use App\Models\FeaturedCollection;
use Inertia\Testing\AssertableInertia as Assert;

test('homepage returns only active featured collections linked to active collections in sort order', function (): void {
    $colSecond = Collection::query()->create([
        'slug' => 'gamis-raya',
        'name' => ['id' => 'Gamis Raya', 'en' => 'Raya Dresses'],
        'is_active' => true,
        'sort_order' => 1,
    ]);

    $colFirst = Collection::query()->create([
        'slug' => 'abaya-harian',
        'name' => ['id' => 'Abaya Harian', 'en' => 'Daily Abaya'],
        'is_active' => true,
        'sort_order' => 2,
    ]);

    $colTieB = Collection::query()->create([
        'slug' => 'khimar-syari',
        'name' => ['id' => 'Khimar Syari', 'en' => 'Syari Khimar'],
        'is_active' => true,
        'sort_order' => 3,
    ]);

    $colInactiveParent = Collection::query()->create([
        'slug' => 'koleksi-nonaktif',
        'name' => ['id' => 'Koleksi Nonaktif', 'en' => 'Inactive Collection'],
        'is_active' => false,
        'sort_order' => 4,
    ]);

    $colInactiveFeatured = Collection::query()->create([
        'slug' => 'pilihan-nonaktif',
        'name' => ['id' => 'Pilihan Nonaktif', 'en' => 'Inactive Featured'],
        'is_active' => true,
        'sort_order' => 5,
    ]);

    $fcSecond = FeaturedCollection::query()->create([
        'collection_id' => $colSecond->id,
        'sort_order' => 2,
        'is_active' => true,
    ]);

    $fcTieB = FeaturedCollection::query()->create([
        'collection_id' => $colTieB->id,
        'sort_order' => 2,
        'is_active' => true,
    ]);

    $fcFirst = FeaturedCollection::query()->create([
        'collection_id' => $colFirst->id,
        'sort_order' => 1,
        'is_active' => true,
    ]);

    FeaturedCollection::query()->create([
        'collection_id' => $colInactiveParent->id,
        'sort_order' => 0,
        'is_active' => true,
    ]);

    FeaturedCollection::query()->create([
        'collection_id' => $colInactiveFeatured->id,
        'sort_order' => 0,
        'is_active' => false,
    ]);

    $this->get('/id')
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->has('featuredCollections', 3)
            ->where('featuredCollections.0.id', $colFirst->id)
            ->where('featuredCollections.0.slug', 'abaya-harian')
            ->where('featuredCollections.0.name', 'Abaya Harian')
            ->where('featuredCollections.1.id', $colSecond->id)
            ->where('featuredCollections.2.id', $colTieB->id));

    expect(FeaturedCollection::query()->activeForStorefront()->pluck('id')->all())
        ->toBe([$fcFirst->id, $fcSecond->id, $fcTieB->id]);
});
