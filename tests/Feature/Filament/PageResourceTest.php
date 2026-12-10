<?php

use App\Enums\PermissionName;
use App\Enums\SystemRole;
use App\Enums\UserRole;
use App\Filament\Resources\Pages\Pages\CreatePage;
use App\Filament\Resources\Pages\Pages\EditPage;
use App\Filament\Resources\Pages\Pages\ListPages;
use App\Models\Page;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\RbacService;
use Database\Seeders\RbacSeeder;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;

beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
});

test('published cms pages are accessible on localized storefront routes without overriding explicit routes', function (): void {
    $customPage = Page::query()->create([
        'slug' => 'kebijakan-garansi',
        'title' => 'Kebijakan Garansi',
        'body' => '<p>Garansi <strong>jahitan</strong> 7 hari.</p><script>alert(1)</script>',
        'is_published' => true,
    ]);

    $returnsPage = Page::query()->create([
        'slug' => 'returns',
        'title' => 'Kebijakan Pengembalian',
        'body' => '<p>Syarat pengembalian produk.</p>',
        'is_published' => true,
    ]);

    foreach (['id', 'en'] as $lang) {
        $this->get("/{$lang}/kebijakan-garansi")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('storefront/page')
                ->where('slug', $customPage->slug)
                ->where('title', 'Kebijakan Garansi')
                ->where('isPreview', false)
                ->where('body', static fn (string $body): bool => str_contains($body, '<strong>jahitan</strong>') && ! str_contains($body, '<script>')));

        $this->get("/{$lang}/returns")
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('storefront/page')
                ->where('slug', $returnsPage->slug)
                ->where('title', 'Kebijakan Pengembalian'));
    }

    // Explicit storefront routes must still resolve to their dedicated Inertia pages.
    $this->get('/id/about')
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page->component('storefront/about'));

    $this->get('/id/blog')
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page->component('storefront/blog-index'));
});

test('draft and missing cms pages return 404 publicly and only authorized staff can preview drafts', function (): void {
    $draft = Page::query()->create([
        'slug' => 'halaman-draft',
        'title' => 'Halaman Draft',
        'body' => '<p>Konten belum terbit.</p>',
        'is_published' => false,
    ]);

    $customer = User::factory()->create(['role' => UserRole::Customer]);

    $this->get('/id/halaman-draft')->assertNotFound();
    $this->get('/en/halaman-draft')->assertNotFound();
    $this->get('/id/halaman-draft?preview=1')->assertNotFound();
    $this->get('/id/halaman-tidak-ada')->assertNotFound();
    $this->get('/id/returns')->assertNotFound();

    $this->actingAs($customer)->get('/id/halaman-draft')->assertNotFound();
    $this->actingAs($customer)->get('/id/halaman-draft?preview=1')->assertNotFound();

    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $previewResponse = $this->actingAs($admin)->get($draft->previewUrl('id'));
    $previewResponse->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('storefront/page')
            ->where('slug', 'halaman-draft')
            ->where('title', 'Halaman Draft')
            ->where('isPreview', true));
});

test('cms page cache invalidates on create, update, slug change, unpublish, and delete', function (): void {
    $page = Page::query()->create([
        'slug' => 'panduan-perawatan',
        'title' => 'Panduan Perawatan Awal',
        'body' => '<p>Cuci manual.</p>',
        'is_published' => true,
    ]);

    // Warm cache
    $this->get('/id/panduan-perawatan')
        ->assertOk()
        ->assertInertia(fn (Assert $inertia): Assert => $inertia->where('title', 'Panduan Perawatan Awal'));

    expect(Cache::has(Page::cacheKeyForSlug('panduan-perawatan')))->toBeTrue();

    // Update title & slug
    $page->update([
        'slug' => 'perawatan-abaya',
        'title' => 'Perawatan Abaya Baru',
        'body' => '<p>Gunakan deterjen lembut.</p>',
    ]);

    $this->get('/id/panduan-perawatan')->assertNotFound();
    $this->get('/id/perawatan-abaya')
        ->assertOk()
        ->assertInertia(fn (Assert $inertia): Assert => $inertia
            ->where('title', 'Perawatan Abaya Baru')
            ->where('body', '<p>Gunakan deterjen lembut.</p>'));

    // Unpublish clears cache and returns 404
    $page->update(['is_published' => false]);
    $this->get('/id/perawatan-abaya')->assertNotFound();

    // Republish and delete clears cache and returns 404
    $page->update(['is_published' => true]);
    $this->get('/id/perawatan-abaya')->assertOk();

    $page->delete();
    $this->get('/id/perawatan-abaya')->assertNotFound();
});

test('page form validates slug format, uniqueness, reserved routes, and auto-generates slug from title', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $this->actingAs($admin);

    Page::query()->create([
        'slug' => 'halaman-eksisting',
        'title' => 'Halaman Eksisting',
        'body' => '<p>Sudah ada.</p>',
        'is_published' => true,
    ]);

    Livewire::test(CreatePage::class)
        ->fillForm([
            'title' => 'Promo Ramadhan 2026!',
        ])
        ->assertFormSet([
            'slug' => 'promo-ramadhan-2026',
        ]);

    // Rejects invalid format
    Livewire::test(CreatePage::class)
        ->fillForm([
            'title' => 'Invalid Format',
            'slug' => 'Invalid Slug/Path',
            'body' => '<p>Test</p>',
        ])
        ->call('create')
        ->assertHasFormErrors(['slug' => 'regex']);

    // Rejects duplicate slug
    Livewire::test(CreatePage::class)
        ->fillForm([
            'title' => 'Duplikat',
            'slug' => 'halaman-eksisting',
            'body' => '<p>Test</p>',
        ])
        ->call('create')
        ->assertHasFormErrors(['slug' => 'unique']);

    // Rejects reserved application slugs
    foreach (['about', 'blog', 'cart', 'checkout', 'admin', 'api', 'login'] as $reservedSlug) {
        Livewire::test(CreatePage::class)
            ->fillForm([
                'title' => 'Reserved Test',
                'slug' => $reservedSlug,
                'body' => '<p>Test</p>',
            ])
            ->call('create')
            ->assertHasFormErrors(['slug']);
    }

    // Allows valid non-reserved slug including predefined CMS slugs like returns
    Livewire::test(CreatePage::class)
        ->fillForm([
            'title' => 'Kebijakan Pengembalian',
            'slug' => 'returns',
            'body' => '<p>Konten pengembalian.</p>',
            'is_published' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Page::query()->where('slug', 'returns')->exists())->toBeTrue();

    // Model-level safeguard rejects reserved slug
    expect(fn () => Page::query()->create([
        'slug' => 'checkout',
        'title' => 'Checkout Fake',
        'body' => '<p>Blocked</p>',
    ]))->toThrow(ValidationException::class);
});

test('page policy rbac enforces permissions and filament actions link to storefront and preview', function (): void {
    $this->seed(RbacSeeder::class);

    $published = Page::query()->create([
        'slug' => 'mitra-reseller',
        'title' => 'Mitra Reseller',
        'body' => '<p>Daftar reseller.</p>',
        'is_published' => true,
    ]);

    $draft = Page::query()->create([
        'slug' => 'draft-katalog',
        'title' => 'Draft Katalog',
        'body' => '<p>Segera hadir.</p>',
        'is_published' => false,
    ]);

    // Finance cannot access pages resource
    $finance = User::factory()->create(['role' => UserRole::Customer]);
    app(RbacService::class)->syncUserRoles($finance, [SystemRole::Finance->value]);

    $this->actingAs($finance);
    $this->get('/admin/pages')->assertForbidden();
    $this->get('/admin/pages/create')->assertForbidden();
    $this->get("/admin/pages/{$published->id}/edit")->assertForbidden();

    // View-only custom role can list and preview/open, but cannot create/edit/delete
    $viewerRole = Role::query()->create([
        'name' => 'Page Viewer',
        'guard_name' => 'web',
    ]);
    $viewerRole->syncPermissions(
        Permission::query()
            ->whereIn('name', [PermissionName::PanelAccess->value, PermissionName::PagesView->value])
            ->get(),
    );

    $viewer = User::factory()->create(['role' => UserRole::Customer]);
    app(RbacService::class)->syncUserRoles($viewer, ['Page Viewer']);

    $this->actingAs($viewer);
    $this->get('/admin/pages')->assertOk();
    $this->get('/admin/pages/create')->assertForbidden();
    $this->get("/admin/pages/{$published->id}/edit")->assertForbidden();

    Livewire::test(ListPages::class)
        ->assertCanSeeTableRecords([$published, $draft])
        ->assertTableActionVisible('openStorefront', $published)
        ->assertTableActionHidden('previewStorefront', $published)
        ->assertTableActionVisible('previewStorefront', $draft)
        ->assertTableActionHidden('openStorefront', $draft)
        ->assertTableActionHidden('edit', $published)
        ->assertTableActionHidden('delete', $published);

    // ContentMarketing can manage pages and see edit/delete/storefront/preview actions
    $contentStaff = User::factory()->create(['role' => UserRole::Customer]);
    app(RbacService::class)->syncUserRoles($contentStaff, [SystemRole::ContentMarketing->value]);

    $this->actingAs($contentStaff);
    $this->get('/admin/pages')->assertOk();
    $this->get('/admin/pages/create')->assertOk();
    $this->get("/admin/pages/{$published->id}/edit")->assertOk();

    Livewire::test(ListPages::class)
        ->assertTableActionVisible('edit', $published)
        ->assertTableActionVisible('delete', $published)
        ->assertTableActionHasUrl('openStorefront', $published->storefrontUrl(), $published)
        ->assertTableActionHasUrl('previewStorefront', $draft->previewUrl(), $draft);

    Livewire::test(EditPage::class, ['record' => $published->getRouteKey()])
        ->assertActionVisible('openStorefront')
        ->assertActionHidden('previewStorefront');

    Livewire::test(EditPage::class, ['record' => $draft->getRouteKey()])
        ->assertActionVisible('previewStorefront')
        ->assertActionHidden('openStorefront');
});
