<?php

test('terms of service page renders in both locales', function (string $lang): void {
    $this->get("/{$lang}/terms")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('storefront/terms'));
})->with(['id', 'en']);
