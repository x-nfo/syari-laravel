<?php

test('how to buy page renders the guide page in both locales', function (string $lang): void {
    $this->get("/{$lang}/how-to-buy")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('storefront/how-to-buy'));
})->with(['id', 'en']);
