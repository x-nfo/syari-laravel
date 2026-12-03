<?php

test('shipping and delivery page renders in both locales', function (string $lang): void {
    $this->get("/{$lang}/shipping")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('storefront/shipping'));
})->with(['id', 'en']);
