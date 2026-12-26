<?php

use App\Models\Carsrc;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Services\BazonService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

afterEach(fn () => CarbonImmutable::setTestNow());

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

test('sync adds active and unfinished completed website reservations to external bazon reserve', function () {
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
    createSyncOrder($product, Order::STATUS_COMPLETED, 4)->update([
        'bazon_export_status' => Order::BAZON_EXPORT_PENDING,
    ]);
    createSyncOrder($product, Order::STATUS_COMPLETED, 1)->update([
        'bazon_export_status' => Order::BAZON_EXPORT_FAILED,
    ]);
    createSyncOrder($product, Order::STATUS_COMPLETED, 5)->update([
        'bazon_export_status' => Order::BAZON_EXPORT_EXPORTED,
    ]);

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

    expect((float) $product->refresh()->reserved)->toBe(8.0)
        ->and((float) $product->amount)->toBe(9.0)
        ->and($product->pictures_urls)->toBe(['https://cdn.example.test/products/901.jpg']);
});

test('incremental sync uses an overlapping v2 window and advances cursor after success', function () {
    CarbonImmutable::setTestNow('2026-12-07 12:00:00 UTC');
    Cache::forever('bazon_products_synced_until', '2026-12-07T10:00:00');
    $carsrc = Carsrc::create(['bazon_id' => 700, 'mark' => 'Toyota']);
    $product = Product::create([
        'bazon_id' => 901,
        'name' => 'Старое название',
        'type' => 'part',
        'price' => 1000,
        'amount' => 5,
        'reserved' => 0,
        'carsrc_id' => $carsrc->id,
    ]);
    $filters = [
        'min_updated_at' => '2026-12-07T09:55:00',
        'max_updated_at' => '2026-12-07T12:00:00',
        'order_by' => 'updated_at',
        'order' => 'asc',
    ];

    $bazon = Mockery::mock(BazonService::class);
    $bazon->shouldReceive('getCarsrcs')->once()->with(0, 500, [
        'min_created_at' => '2026-12-07T09:55:00',
        'max_created_at' => '2026-12-07T12:00:00',
    ])->andReturn(['found' => 0, 'carsrcs' => []]);
    $bazon->shouldReceive('getProductsWithChars')->once()->with(0, 500, $filters)->andReturn([
        'found' => 1,
        'products_with_chars' => [[
            'id' => 901,
            'name' => 'Обновлённое название',
            'type' => 'part',
            'price' => 1200,
            'amount' => 8,
            'reserved' => 1,
            'carsrc_id' => 700,
        ]],
    ]);
    $bazon->shouldReceive('getProductsWithChars')->once()->with(0, 500, [
        ...$filters,
        'only_archived' => true,
    ])->andReturn(['found' => 0, 'products_with_chars' => []]);
    $this->instance(BazonService::class, $bazon);

    $this->artisan('bazon:sync-products', ['--incremental' => true])->assertSuccessful();

    expect($product->refresh()->name)->toBe('Обновлённое название')
        ->and((float) $product->price)->toBe(1200.0)
        ->and((float) $product->amount)->toBe(8.0)
        ->and($product->carsrc_id)->toBe($carsrc->id)
        ->and(Cache::get('bazon_products_synced_until'))->toBe('2026-12-07T12:00:00');
});

test('incremental sync hides products returned by the archived delta', function () {
    CarbonImmutable::setTestNow('2026-12-07 12:00:00 UTC');
    Cache::forever('bazon_products_synced_until', '2026-12-07T11:00:00');
    $product = Product::create([
        'bazon_id' => 901,
        'name' => 'Архивная деталь',
        'type' => 'part',
        'price' => 1000,
        'amount' => 5,
        'reserved' => 0,
    ]);
    $filters = [
        'min_updated_at' => '2026-12-07T10:55:00',
        'max_updated_at' => '2026-12-07T12:00:00',
        'order_by' => 'updated_at',
        'order' => 'asc',
    ];

    $bazon = Mockery::mock(BazonService::class);
    $bazon->shouldReceive('getCarsrcs')->once()->andReturn(['found' => 0, 'carsrcs' => []]);
    $bazon->shouldReceive('getProductsWithChars')->once()->with(0, 500, $filters)
        ->andReturn(['found' => 0, 'products_with_chars' => []]);
    $bazon->shouldReceive('getProductsWithChars')->once()->with(0, 500, [
        ...$filters,
        'only_archived' => true,
    ])->andReturn([
        'found' => 1,
        'products_with_chars' => [[
            'id' => 901,
            'name' => 'Архивная деталь',
            'type' => 'part',
            'price' => 1000,
            'amount' => 5,
            'reserved' => 0,
        ]],
    ]);
    $this->instance(BazonService::class, $bazon);

    $this->artisan('bazon:sync-products', ['--incremental' => true])->assertSuccessful();

    expect((float) $product->refresh()->amount)->toBe(0.0)
        ->and($product->available)->toBe(0.0);
});

test('incremental sync falls back to a full sync when cursor is missing', function () {
    CarbonImmutable::setTestNow('2026-12-07 12:00:00 UTC');
    Cache::forget('bazon_products_synced_until');
    $bazon = Mockery::mock(BazonService::class);
    $bazon->shouldReceive('getCarsrcs')->once()->with(0, 500)
        ->andReturn(['found' => 0, 'carsrcs' => []]);
    $bazon->shouldReceive('getProductsWithChars')->once()->with(0, 500)
        ->andReturn(['found' => 0, 'products_with_chars' => []]);
    $this->instance(BazonService::class, $bazon);

    $this->artisan('bazon:sync-products', ['--incremental' => true])->assertSuccessful();

    expect(Cache::get('bazon_products_synced_until'))->toBe('2026-12-07T12:00:00');
});

test('incremental sync does not advance cursor when the api fails', function () {
    CarbonImmutable::setTestNow('2026-12-07 12:00:00 UTC');
    Cache::forever('bazon_products_synced_until', '2026-12-07T10:00:00');
    $bazon = Mockery::mock(BazonService::class);
    $bazon->shouldReceive('getCarsrcs')->once()->andReturn(['found' => 0, 'carsrcs' => []]);
    $bazon->shouldReceive('getProductsWithChars')->once()->andThrow(new RuntimeException('API unavailable'));
    $this->instance(BazonService::class, $bazon);

    expect(fn () => Artisan::call('bazon:sync-products', ['--incremental' => true]))
        ->toThrow(RuntimeException::class, 'API unavailable');

    expect(Cache::get('bazon_products_synced_until'))->toBe('2026-12-07T10:00:00');
});
