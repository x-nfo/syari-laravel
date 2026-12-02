<?php

test('privacy policy page renders in both locales', function (string $lang): void {
    $this->get("/{$lang}/privacy")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('storefront/privacy'));
})->with(['id', 'en']);
