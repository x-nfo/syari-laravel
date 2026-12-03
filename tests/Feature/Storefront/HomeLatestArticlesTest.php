<?php

use App\Models\Article;

test('homepage lists the three latest published articles', function (): void {
    $older = Article::query()->create([
        'slug' => 'artikel-lama',
        'title' => 'Artikel Lama',
        'body' => 'Isi artikel lama.',
        'is_published' => true,
        'published_at' => now()->subDays(3),
    ]);

    $newest = Article::query()->create([
        'slug' => 'artikel-terbaru',
        'title' => 'Artikel Terbaru',
        'body' => 'Isi artikel terbaru.',
        'is_published' => true,
        'published_at' => now()->subDay(),
    ]);

    $middle = Article::query()->create([
        'slug' => 'artikel-tengah',
        'title' => 'Artikel Tengah',
        'body' => 'Isi artikel tengah.',
        'is_published' => true,
        'published_at' => now()->subDays(2),
    ]);

    Article::query()->create([
        'slug' => 'artikel-draf',
        'title' => 'Artikel Draf',
        'body' => 'Belum terbit.',
        'is_published' => false,
        'published_at' => now(),
    ]);

    Article::query()->create([
        'slug' => 'artikel-keempat',
        'title' => 'Artikel Keempat',
        'body' => 'Terbit paling lama.',
        'is_published' => true,
        'published_at' => now()->subDays(4),
    ]);

    $this->get('/id')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('latestArticles', 3)
            ->where('latestArticles.0.id', $newest->id)
            ->where('latestArticles.1.id', $middle->id)
            ->where('latestArticles.2.id', $older->id));
});
