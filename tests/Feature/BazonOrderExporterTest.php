<?php

use App\Models\Order;
use App\Models\OrderItem;
use App\Services\BazonOrderExporter;
use App\Services\BazonService;

function createBazonExportOrder(): Order
{
    $order = Order::create([
        'number' => 'ORD-00042',
        'customer_name' => 'Тестовый клиент',
        'customer_phone' => '+7 (999) 000-00-00',
        'customer_email' => 'customer@example.test',
        'delivery_type' => 'delivery',
        'delivery_company' => 'cdek',
        'delivery_city' => 'Новосибирск',
        'delivery_point' => 'Пункт выдачи',
        'status' => Order::STATUS_NEW,
        'total' => 2400,
    ]);

    OrderItem::create([
        'order_id' => $order->id,
        'bazon_id' => 42,
        'name' => 'Щётка стеклоочистителя',
        'price' => 1200,
        'quantity' => 2,
        'subtotal' => 2400,
    ]);

    return $order;
}

test('order export is disabled by default', function () {
    config()->set('services.bazon.orders.enabled', false);
    $bazon = Mockery::mock(BazonService::class);
    $bazon->shouldNotReceive('createSale');

    app()->instance(BazonService::class, $bazon);

    app(BazonOrderExporter::class)->export(createBazonExportOrder());
})->throws(LogicException::class, 'Экспорт заказов в Bazon отключён');

test('order export builds a v2 sale with stable reconciliation key and storage', function () {
    config()->set('services.bazon.orders.enabled', true);
    config()->set('services.bazon.orders.storage_id', 5);
    config()->set('services.bazon.orders.sale_source_id', 1);

    $bazon = Mockery::mock(BazonService::class);
    $bazon->shouldReceive('getSaleDocuments')->once()->andReturn(['found' => 0, 'documents' => []]);
    $bazon->shouldReceive('createSale')->once()->withArgs(function (array $payload) {
        return $payload['sale_source_id'] === 1
            && ! array_key_exists('source', $payload)
            && ! array_key_exists('source_id', $payload)
            && $payload['delivery_comment'] === 'remelems.ru:ORD-00042'
            && $payload['storage_id'] === 5
            && $payload['reserve'] === false
            && $payload['source_data']['customer_phone'] === '+7 (999) 000-00-00'
            && $payload['items'] === [[
                'product_id' => 42,
                'amount' => 2,
                'cost' => 1200.0,
                'storage_id' => 5,
            ]];
    })->andReturn(['document' => ['id' => 100]]);

    app()->instance(BazonService::class, $bazon);
    $result = app(BazonOrderExporter::class)->export(createBazonExportOrder());

    expect($result['document']['id'])->toBe(100);
});

test('pickup order export omits empty comment and adds reconciliation key', function () {
    config()->set('services.bazon.orders.enabled', true);
    config()->set('services.bazon.orders.storage_id', 1);
    config()->set('services.bazon.orders.sale_source_id', 1);
    $order = createBazonExportOrder();
    $order->update([
        'delivery_type' => 'pickup',
        'delivery_company' => null,
        'delivery_city' => null,
        'delivery_point' => null,
        'customer_email' => null,
    ]);

    $bazon = Mockery::mock(BazonService::class);
    $bazon->shouldReceive('getSaleDocuments')->once()->andReturn(['found' => 0, 'documents' => []]);
    $bazon->shouldReceive('createSale')->once()->withArgs(fn (array $payload) => ! array_key_exists('comment', $payload)
        && $payload['delivery_comment'] === 'remelems.ru:ORD-00042'
        && ! array_key_exists('customer_email', $payload['source_data']))
        ->andReturn(['document' => ['id' => 101]]);
    app()->instance(BazonService::class, $bazon);

    $result = app(BazonOrderExporter::class)->export($order);

    expect($result['document']['id'])->toBe(101);
});
