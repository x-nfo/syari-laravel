<?php

use App\Enums\UserRole;
use App\Filament\Resources\Articles\Pages\CreateArticle;
use App\Filament\Resources\Articles\Pages\EditArticle;
use App\Models\Article;
use App\Models\User;
use App\Support\ContentBlocks;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
});

test('saving a builder block persists json content and renders through the presenter', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $article = Article::query()->create([
        'slug' => 'builder-test',
        'title' => 'Builder Test',
        'body' => '',
    ]);

    $this->actingAs($admin);

    Livewire::test(EditArticle::class, ['record' => $article->getRouteKey()])
        ->fillForm([
            'content' => [
                [
                    'type' => 'heading',
                    'data' => ['text' => 'Judul Blok', 'level' => 'h2', 'align' => 'left'],
                ],
                [
                    'type' => 'paragraph',
                    'data' => ['content' => '<p>Isi <strong>tebal</strong>.</p>'],
                ],
            ],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $article->refresh();

    expect($article->content)->toHaveCount(2)
        ->and($article->contentBlocks())->toHaveCount(2)
        ->and(ContentBlocks::present($article->contentBlocks())[1]['data']['html'])
        ->toContain('<strong>tebal</strong>');
});

test('creating an article from admin without body succeeds with builder content', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $this->actingAs($admin);

    Livewire::test(CreateArticle::class)
        ->fillForm([
            'slug' => 'pay-day-sale',
            'title' => 'Pay Day Sale',
            'excerpt' => 'Promo Pay Day Sale.',
            'content' => [
                [
                    'type' => 'heading',
                    'data' => ['text' => 'Payday Sale', 'level' => 'h2', 'align' => 'left'],
                ],
                [
                    'type' => 'paragraph',
                    'data' => ['content' => '<p>Detail promo.</p>'],
                ],
            ],
            'is_published' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $article = Article::query()->where('slug', 'pay-day-sale')->first();

    expect($article)->not->toBeNull()
        ->and($article->content)->toHaveCount(2)
        ->and($article->contentBlocks())->toHaveCount(2);
});

test('article creation validates slug format and column max lengths', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $this->actingAs($admin);

    Livewire::test(CreateArticle::class)
        ->fillForm([
            'slug' => 'pay day/sale',
            'title' => str_repeat('a', 256),
            'excerpt' => str_repeat('b', 5001),
        ])
        ->call('create')
        ->assertHasFormErrors([
            'slug' => 'alpha_dash',
            'title' => 'max',
            'excerpt' => 'max',
        ]);
});

test('article form auto-generates slug from title when slug is blank', function (): void {
    $admin = User::factory()->create(['role' => UserRole::Admin]);

    $this->actingAs($admin);

    Livewire::test(CreateArticle::class)
        ->fillForm([
            'title' => 'Promo Pay Day Sale!',
        ])
        ->assertFormSet([
            'slug' => 'promo-pay-day-sale',
        ]);
});
