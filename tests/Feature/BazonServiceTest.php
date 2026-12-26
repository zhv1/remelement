<?php

use App\Services\BazonService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config()->set('services.bazon.api_url', 'https://bazon.test/external-api/v2');
    Cache::put('bazon_access_token', 'test-token', 840);
});

test('v2 products are requested with full characteristics and normalized for catalog', function () {
    Http::fake([
        'https://bazon.test/external-api/v2/getProducts*' => Http::response([
            'offset' => 0,
            'limit' => 500,
            'found' => 1,
            'products' => [[
                'id' => 42,
                'name' => 'Щётка стеклоочистителя',
                'type' => 'part',
                'price' => 1200,
                'amount' => 3,
                'reserved' => 1,
                'chars' => [
                    'comment' => 'Для переднего стекла',
                    'chars_part' => [
                        'carsrc' => '7',
                        'partname_name' => 'Щётка стеклоочистителя',
                        'manufacturer' => 'Bosch',
                        'mfrnumber' => 'A 123',
                        'crossnumbers' => 'OEM-1, OEM-2',
                        'left_right' => 'Лев.',
                        'front_back' => 'Перед.',
                    ],
                    'chars_wheel' => [],
                ],
            ]],
        ]),
    ]);

    $data = app(BazonService::class)->getProductsWithChars();
    $product = $data['products_with_chars'][0];

    expect($product['partname_name'])->toBe('Щётка стеклоочистителя')
        ->and($product['comment'])->toBe('Для переднего стекла')
        ->and($product['carsrc_id'])->toBe('7')
        ->and($product['left_right_rus'])->toBe('Лев.')
        ->and($product['front_back_rus'])->toBe('Перед.')
        ->and($product['crossnumbers'])->toBe(['OEM-1', 'OEM-2'])
        ->and($product)->not->toHaveKey('chars');

    Http::assertSent(function ($request) {
        parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);

        return $request->method() === 'GET'
            && str_starts_with($request->url(), 'https://bazon.test/external-api/v2/getProducts?')
            && $query['order_by'] === 'id'
            && $query['with'] === 'chars_full'
            && $request->hasHeader('Authorization', 'Bearer test-token');
    });
});

test('read requests honor retry after and return the successful v2 response', function () {
    Http::fakeSequence('https://bazon.test/external-api/v2/getStorages')
        ->push(['error' => ['code' => 'RATE_LIMIT']], 429, ['Retry-After' => '0'])
        ->push(['storages' => [['id' => 5, 'name' => 'Основной склад']]], 200);

    $data = app(BazonService::class)->getStorages();

    expect($data['storages'][0]['id'])->toBe(5);
    Http::assertSentCount(2);
});

test('product details include pictures omitted by the product list', function () {
    Http::fake([
        'https://bazon.test/external-api/v2/getProduct*' => Http::response([
            'product' => [
                'id' => 42,
                'name' => 'Щётка стеклоочистителя',
                'type' => 'part',
                'pictures_urls' => ['https://cdn.example.test/42.jpg'],
                'chars' => ['chars_part' => [], 'chars_wheel' => []],
            ],
        ]),
    ]);

    $product = app(BazonService::class)->getProduct(42);

    expect($product['pictures_urls'])->toBe(['https://cdn.example.test/42.jpg']);
});

test('sale create validation errors are exposed and post is not retried', function () {
    Http::fake([
        'https://bazon.test/external-api/v2/saleCreate' => Http::response([
            'error' => [
                'code' => 'VALIDATION_FAILED',
                'message' => 'Проверьте параметры сделки',
                'details' => ['storage_id' => ['Некорректный склад']],
            ],
        ], 422),
    ]);

    expect(fn () => app(BazonService::class)->createSale(['storage_id' => 5]))
        ->toThrow(RuntimeException::class, 'Некорректный склад');

    Http::assertSentCount(1);
});

test('v2 incremental filters are forwarded to the products endpoint', function () {
    Http::fake([
        'https://bazon.test/external-api/v2/getProducts*' => Http::response([
            'offset' => 0,
            'limit' => 500,
            'found' => 0,
            'products' => [],
        ]),
    ]);

    app(BazonService::class)->getProductsWithChars(0, 500, [
        'min_updated_at' => '2026-12-07T09:55:00',
        'max_updated_at' => '2026-12-07T12:00:00',
        'order_by' => 'updated_at',
        'only_archived' => true,
    ]);

    Http::assertSent(function ($request) {
        parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);

        return $query['min_updated_at'] === '2026-12-07T09:55:00'
            && $query['max_updated_at'] === '2026-12-07T12:00:00'
            && $query['order_by'] === 'updated_at'
            && $query['order'] === 'asc'
            && $query['only_archived'] === 'true'
            && $query['with'] === 'chars_full';
    });
});
