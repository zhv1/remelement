<?php

use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Models\Order;
use App\Models\User;
use App\Services\OrderService;
use Livewire\Livewire;

test('guest is redirected from admin panel to admin login', function () {
    $this->get('/admin')->assertRedirectContains('/admin/login');
});

test('user with admin email can access admin panel, others get 403', function () {
    config()->set('admin.emails', ['admin@example.com']);

    $admin = User::factory()->create(['email' => 'admin@example.com']);
    $regular = User::factory()->create(['email' => 'user@example.com']);

    $this->actingAs($admin)->get('/admin/orders')->assertOk();
    $this->actingAs($regular)->get('/admin/orders')->assertForbidden();
});

test('completed order shows bazon export details in admin panel', function () {
    config()->set('admin.emails', ['admin@example.com']);
    $admin = User::factory()->create(['email' => 'admin@example.com']);
    $order = Order::create([
        'number' => 'ORD-BAZON-UI',
        'customer_name' => 'Тест',
        'customer_phone' => '+79990000001',
        'delivery_type' => 'pickup',
        'status' => Order::STATUS_COMPLETED,
        'total' => 0,
        'bazon_export_status' => Order::BAZON_EXPORT_FAILED,
        'bazon_export_error' => 'Ошибка соединения',
    ]);

    $this->actingAs($admin)
        ->get("/admin/orders/{$order->id}/edit")
        ->assertOk()
        ->assertSee('Bazon');

    Livewire::test(EditOrder::class, ['record' => $order->getRouteKey()])
        ->assertSchemaStateSet([
            'bazon_export_status' => Order::BAZON_EXPORT_STATUS_LABELS[Order::BAZON_EXPORT_FAILED],
            'bazon_export_error' => 'Ошибка соединения',
        ]);
});

test('order status can be changed through order service', function () {
    $order = Order::create([
        'number' => 'ORD-TEST1',
        'customer_name' => 'Тест',
        'customer_phone' => '+79990000001',
        'delivery_type' => 'pickup',
        'status' => 'new',
        'total' => 0,
    ]);

    app(OrderService::class)->changeStatus($order, 'ready');

    expect($order->refresh()->status)->toBe('ready');
});
