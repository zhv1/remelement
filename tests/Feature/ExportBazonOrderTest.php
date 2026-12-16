<?php

use App\Jobs\ExportBazonOrder;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\BazonOrderExporter;
use App\Services\BazonService;

function createExportJobOrder(string $exportStatus = Order::BAZON_EXPORT_PENDING): Order
{
    $order = Order::create([
        'number' => 'ORD-00042',
        'customer_name' => 'Тестовый клиент',
        'customer_phone' => '+7 (999) 000-00-00',
        'delivery_type' => 'pickup',
        'status' => Order::STATUS_NEW,
        'bazon_export_status' => $exportStatus,
        'total' => 1200,
    ]);

    OrderItem::create([
        'order_id' => $order->id,
        'bazon_id' => 42,
        'name' => 'Щётка стеклоочистителя',
        'price' => 1200,
        'quantity' => 1,
        'subtotal' => 1200,
    ]);

    return $order;
}

function handleExportJob(Order $order): void
{
    (new ExportBazonOrder($order->id))->handle(app(BazonOrderExporter::class));
}

beforeEach(function () {
    config()->set('services.bazon.orders.enabled', true);
    config()->set('services.bazon.orders.storage_id', 5);
});

test('confirmed bazon sale and reservation complete the order export', function () {
    $order = createExportJobOrder();
    $bazon = Mockery::mock(BazonService::class);
    $bazon->shouldReceive('createSale')->once()->andReturn([
        'document' => ['id' => 100],
        'items_errors' => [],
        'reservation' => ['reserved' => true, 'items_errors' => []],
    ]);
    $this->instance(BazonService::class, $bazon);

    handleExportJob($order);

    $order->refresh();
    expect($order->bazon_export_status)->toBe(Order::BAZON_EXPORT_RESERVED)
        ->and($order->bazon_document_id)->toBe(100)
        ->and($order->bazon_export_attempts)->toBe(1)
        ->and($order->bazon_exported_at)->not->toBeNull()
        ->and($order->bazon_export_error)->toBeNull();
});

test('reserved order is not exported twice', function () {
    $order = createExportJobOrder(Order::BAZON_EXPORT_RESERVED);
    $order->update(['bazon_document_id' => 100]);
    $bazon = Mockery::mock(BazonService::class);
    $bazon->shouldNotReceive('createSale');
    $this->instance(BazonService::class, $bazon);

    handleExportJob($order);

    expect($order->refresh()->bazon_export_attempts)->toBe(0);
});

test('existing bazon document prevents a duplicate sale', function () {
    $order = createExportJobOrder();
    $order->update(['bazon_document_id' => 100]);
    $bazon = Mockery::mock(BazonService::class);
    $bazon->shouldNotReceive('createSale');
    $this->instance(BazonService::class, $bazon);

    handleExportJob($order);

    expect($order->refresh()->bazon_export_status)->toBe(Order::BAZON_EXPORT_NEEDS_REVIEW)
        ->and($order->bazon_export_attempts)->toBe(0)
        ->and($order->bazon_export_error)->toContain('повторной сделки запрещено');
});

test('api failure requires review instead of an automatic retry', function () {
    $order = createExportJobOrder();
    $bazon = Mockery::mock(BazonService::class);
    $bazon->shouldReceive('createSale')->once()->andThrow(new RuntimeException('API unavailable'));
    $this->instance(BazonService::class, $bazon);

    handleExportJob($order);

    $order->refresh();
    expect($order->bazon_export_status)->toBe(Order::BAZON_EXPORT_NEEDS_REVIEW)
        ->and($order->bazon_export_attempts)->toBe(1)
        ->and($order->bazon_export_error)->toBe('API unavailable')
        ->and($order->bazon_exported_at)->toBeNull();

    handleExportJob($order);
});

test('unconfirmed or partial reservation requires review', function (array $response) {
    $order = createExportJobOrder();
    $bazon = Mockery::mock(BazonService::class);
    $bazon->shouldReceive('createSale')->once()->andReturn($response);
    $this->instance(BazonService::class, $bazon);

    handleExportJob($order);

    $order->refresh();
    expect($order->bazon_export_status)->toBe(Order::BAZON_EXPORT_NEEDS_REVIEW)
        ->and($order->bazon_document_id)->toBe(100)
        ->and($order->bazon_exported_at)->toBeNull()
        ->and($order->bazon_export_error)->toContain('ручная сверка');
})->with([
    'item errors' => [[
        'document' => ['id' => 100],
        'items_errors' => [['product_id' => 42, 'error' => 'Недостаточно остатка']],
        'reservation' => ['reserved' => true, 'items_errors' => []],
    ]],
    'missing reservation' => [[
        'document' => ['id' => 100],
        'items_errors' => [],
        'reservation' => null,
    ]],
    'reservation rejected' => [[
        'document' => ['id' => 100],
        'items_errors' => [],
        'reservation' => ['reserved' => false, 'items_errors' => []],
    ]],
    'reservation item errors' => [[
        'document' => ['id' => 100],
        'items_errors' => [],
        'reservation' => [
            'reserved' => true,
            'items_errors' => [['product_id' => 42, 'required' => 1, 'available' => 0]],
        ],
    ]],
]);
