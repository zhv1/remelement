<?php

use App\Models\Carsrc;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Services\BazonService;
use Illuminate\Support\Str;

function createSyncOrder(Product $product, string $status, int $quantity): Order
{
    $order = Order::create([
        'number' => (string) Str::uuid(),
        'customer_name' => 'Тестовый клиент',
        'customer_phone' => '+79990000000',
        'delivery_type' => 'pickup',
        'status' => $status,
        'total' => $product->price * $quantity,
    ]);

    OrderItem::create([
        'order_id' => $order->id,
        'product_id' => $product->id,
        'bazon_id' => $product->bazon_id,
        'name' => $product->name,
        'price' => $product->price,
        'quantity' => $quantity,
        'subtotal' => $product->price * $quantity,
    ]);

    return $order;
}

test('sync maps external donor ids to local carsrc ids', function () {
    $carsrc = Carsrc::create([
        'bazon_id' => 700,
        'mark' => 'Toyota',
        'model' => 'Старая модель',
    ]);

    $bazon = Mockery::mock(BazonService::class);
    $bazon->shouldReceive('getCarsrcs')->once()->with(0, 500)->andReturn([
        'found' => 1,
        'carsrcs' => [[
            'id' => 700,
            'mark' => 'Toyota',
            'model' => 'Corolla',
            'year' => '2005',
        ]],
    ]);
    $bazon->shouldReceive('getProductsWithChars')->once()->with(0, 500)->andReturn([
        'found' => 1,
        'products_with_chars' => [[
            'id' => 900,
            'name' => 'Крыло Toyota Corolla',
            'type' => 'part',
            'price' => 2500,
            'amount' => 1,
            'reserved' => 0,
            'carsrc_id' => 700,
        ]],
    ]);
    $bazon->shouldReceive('getProduct')->once()->with(900)->andReturn([
        'id' => 900,
        'name' => 'Крыло Toyota Corolla',
        'type' => 'part',
        'price' => 2500,
        'amount' => 1,
        'reserved' => 0,
        'carsrc_id' => 700,
        'pictures_urls' => ['https://cdn.example.test/products/900.jpg'],
    ]);
    $this->instance(BazonService::class, $bazon);

    $this->artisan('bazon:sync-products')->assertSuccessful();

    $product = Product::query()->where('bazon_id', 900)->firstOrFail();
    expect($carsrc->id)->not->toBe(700)
        ->and($product->carsrc_id)->toBe($carsrc->id)
        ->and($product->carsrc->bazon_id)->toBe(700)
        ->and($product->carsrc->model)->toBe('Corolla')
        ->and($product->pictures_urls)->toBe(['https://cdn.example.test/products/900.jpg']);
});

test('sync adds active website reservations to external bazon reserve', function () {
    $product = Product::create([
        'bazon_id' => 901,
        'name' => 'Тестовая деталь',
        'type' => 'part',
        'price' => 1000,
        'amount' => 10,
        'reserved' => 4,
        'pictures_urls' => ['https://cdn.example.test/products/901.jpg'],
    ]);
    createSyncOrder($product, Order::STATUS_READY, 2);
    createSyncOrder($product, Order::STATUS_CANCELLED, 3);
    createSyncOrder($product, Order::STATUS_COMPLETED, 1);

    $bazon = Mockery::mock(BazonService::class);
    $bazon->shouldReceive('getCarsrcs')->once()->with(0, 500)->andReturn([
        'found' => 0,
        'carsrcs' => [],
    ]);
    $bazon->shouldReceive('getProductsWithChars')->once()->with(0, 500)->andReturn([
        'found' => 1,
        'products_with_chars' => [[
            'id' => 901,
            'name' => 'Тестовая деталь',
            'type' => 'part',
            'price' => 1000,
            'amount' => 9,
            'reserved' => 1,
        ]],
    ]);
    $this->instance(BazonService::class, $bazon);

    $this->artisan('bazon:sync-products')->assertSuccessful();

    expect((float) $product->refresh()->reserved)->toBe(3.0)
        ->and((float) $product->amount)->toBe(9.0)
        ->and($product->pictures_urls)->toBe(['https://cdn.example.test/products/901.jpg']);
});
