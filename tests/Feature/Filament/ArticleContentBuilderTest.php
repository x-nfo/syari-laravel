<?php

use App\Enums\UserRole;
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
