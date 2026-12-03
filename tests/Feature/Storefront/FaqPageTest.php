<?php

test('faq page renders the faq page in both locales', function (string $lang): void {
    $this->get("/{$lang}/faq")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('storefront/faq'));
})->with(['id', 'en']);
