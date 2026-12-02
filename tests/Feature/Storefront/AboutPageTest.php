<?php

test('about page renders the editorial story page', function (string $lang): void {
    $this->get("/{$lang}/about")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('storefront/about'));
})->with(['id', 'en']);
