<?php

use App\Jobs\ExportOrderToBazon;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\BazonOrderExporter;
use App\Services\BazonService;
use App\Services\OrderService;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

function createQueuedBazonOrder(string $exportStatus = Order::BAZON_EXPORT_PENDING): Order
{
    $order = Order::create([
        'number' => 'ORD-QUEUE-'.strtoupper((string) str()->uuid()),
        'customer_name' => 'Тестовый клиент',
        'customer_phone' => '+7 (999) 000-00-00',
        'delivery_type' => 'pickup',
        'status' => Order::STATUS_COMPLETED,
        'total' => 1200,
        'bazon_export_status' => $exportStatus,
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

beforeEach(function () {
    config()->set('services.bazon.orders.enabled', true);
    config()->set('services.bazon.orders.storage_id', 5);
    config()->set('services.bazon.orders.sale_source_id', 1);
});

test('completing an order queues bazon export only when integration is enabled', function () {
    Queue::fake();
    $order = createQueuedBazonOrder(Order::BAZON_EXPORT_NOT_REQUESTED);
    $order->update(['status' => Order::STATUS_READY]);

    app(OrderService::class)->changeStatus($order, Order::STATUS_COMPLETED);

    expect($order->refresh()->bazon_export_status)->toBe(Order::BAZON_EXPORT_PENDING);
    Queue::assertPushed(ExportOrderToBazon::class, fn (ExportOrderToBazon $job) => $job->orderId === $order->id);
});

test('completing an order keeps export unrequested when integration is disabled', function () {
    Queue::fake();
    config()->set('services.bazon.orders.enabled', false);
    $order = createQueuedBazonOrder(Order::BAZON_EXPORT_NOT_REQUESTED);
    $order->update(['status' => Order::STATUS_READY]);

    app(OrderService::class)->changeStatus($order, Order::STATUS_COMPLETED);

    expect($order->refresh()->bazon_export_status)->toBe(Order::BAZON_EXPORT_NOT_REQUESTED);
    Queue::assertNothingPushed();
});

test('export job stores bazon sale id and exported state', function () {
    $order = createQueuedBazonOrder();
    $bazon = Mockery::mock(BazonService::class);
    $bazon->shouldReceive('getSaleDocuments')->once()->andReturn(['found' => 0, 'documents' => []]);
    $bazon->shouldReceive('createSale')->once()->andReturn(['document' => ['id' => 100]]);
    app()->instance(BazonService::class, $bazon);

    (new ExportOrderToBazon($order->id))->handle(app(BazonOrderExporter::class));

    $order->refresh();
    expect($order->bazon_export_status)->toBe(Order::BAZON_EXPORT_EXPORTED)
        ->and($order->bazon_sale_id)->toBe(100)
        ->and($order->bazon_export_attempts)->toBe(1)
        ->and($order->bazon_exported_at)->not->toBeNull()
        ->and($order->bazon_export_error)->toBeNull();
});

test('export job reconciles an existing sale instead of creating a duplicate', function () {
    $order = createQueuedBazonOrder();
    $bazon = Mockery::mock(BazonService::class);
    $bazon->shouldReceive('getSaleDocuments')->once()->andReturn([
        'found' => 1,
        'documents' => [[
            'id' => 101,
            'sale_source_id' => 1,
            'delivery_comment' => "remelems.ru:{$order->number}",
        ]],
    ]);
    $bazon->shouldNotReceive('createSale');
    app()->instance(BazonService::class, $bazon);

    (new ExportOrderToBazon($order->id))->handle(app(BazonOrderExporter::class));

    expect($order->refresh()->bazon_export_status)->toBe(Order::BAZON_EXPORT_EXPORTED)
        ->and($order->bazon_sale_id)->toBe(101);
});

test('export job does not call api for an already exported or processing order', function (string $status) {
    $order = createQueuedBazonOrder($status);
    $bazon = Mockery::mock(BazonService::class);
    $bazon->shouldNotReceive('getSaleDocuments');
    $bazon->shouldNotReceive('createSale');
    app()->instance(BazonService::class, $bazon);

    (new ExportOrderToBazon($order->id))->handle(app(BazonOrderExporter::class));

    expect($order->refresh()->bazon_export_status)->toBe($status)
        ->and($order->bazon_export_attempts)->toBe(0);
})->with([
    Order::BAZON_EXPORT_EXPORTED,
    Order::BAZON_EXPORT_PROCESSING,
]);

test('export job records api failure without retrying sale create automatically', function () {
    $order = createQueuedBazonOrder();
    $bazon = Mockery::mock(BazonService::class);
    $bazon->shouldReceive('getSaleDocuments')->once()->andReturn(['found' => 0, 'documents' => []]);
    $bazon->shouldReceive('createSale')->once()->andThrow(new RuntimeException('Bazon saleCreate: ошибка соединения'));
    app()->instance(BazonService::class, $bazon);
    $job = new ExportOrderToBazon($order->id);

    $job->handle(app(BazonOrderExporter::class));

    $order->refresh();
    expect($job->tries)->toBe(1)
        ->and($order->bazon_export_status)->toBe(Order::BAZON_EXPORT_FAILED)
        ->and($order->bazon_export_attempts)->toBe(1)
        ->and($order->bazon_export_error)->toContain('ошибка соединения');
});

test('export job records missing storage without calling bazon api', function () {
    config()->set('services.bazon.orders.storage_id', null);
    $order = createQueuedBazonOrder();
    $bazon = Mockery::mock(BazonService::class);
    $bazon->shouldNotReceive('getSaleDocuments');
    $bazon->shouldNotReceive('createSale');
    app()->instance(BazonService::class, $bazon);

    (new ExportOrderToBazon($order->id))->handle(app(BazonOrderExporter::class));

    expect($order->refresh()->bazon_export_status)->toBe(Order::BAZON_EXPORT_FAILED)
        ->and($order->bazon_export_error)->toContain('склад');
});

test('only a failed completed order can be queued for export again', function () {
    Queue::fake();
    $order = createQueuedBazonOrder(Order::BAZON_EXPORT_FAILED);

    app(OrderService::class)->retryBazonExport($order);

    expect($order->refresh()->bazon_export_status)->toBe(Order::BAZON_EXPORT_PENDING);
    Queue::assertPushed(ExportOrderToBazon::class);

    expect(fn () => app(OrderService::class)->retryBazonExport($order->refresh()))
        ->toThrow(ValidationException::class);
});
