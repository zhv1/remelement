<?php

use App\Models\Product;

test('static pages render', function (string $url, string $component) {
    $this->get($url)
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component($component));
})->with([
    ['/about', 'About'],
    ['/delivery', 'Delivery'],
    ['/contacts', 'Contacts'],
]);

test('sitemap lists available products without fully reserved ones', function () {
    $available = Product::create([
        'bazon_id' => 8001,
        'name' => 'Доступная деталь',
        'type' => 'part',
        'price' => 1000,
        'amount' => 2,
        'reserved' => 0,
    ]);
    $reserved = Product::create([
        'bazon_id' => 8002,
        'name' => 'Зарезервированная деталь',
        'type' => 'part',
        'price' => 1000,
        'amount' => 2,
        'reserved' => 2,
    ]);

    $this->get('/sitemap.xml')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
        ->assertSee(route('catalog.show', $available), false)
        ->assertDontSee(route('catalog.show', $reserved), false);
});
