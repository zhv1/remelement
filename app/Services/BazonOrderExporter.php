<?php

namespace App\Services;

use App\Models\Order;
use LogicException;

class BazonOrderExporter
{
    public function __construct(protected BazonService $bazon) {}

    public function export(Order $order): array
    {
        if (! config('services.bazon.orders.enabled')) {
            throw new LogicException('Экспорт заказов в Bazon отключён');
        }

        $storageId = (int) config('services.bazon.orders.storage_id');
        if ($storageId < 1) {
            throw new LogicException('Для экспорта заказов в Bazon необходимо указать склад выдачи');
        }

        $order->loadMissing('items');
        if ($order->items->isEmpty()) {
            throw new LogicException("Заказ {$order->number} не содержит товаров");
        }
        if ($order->items->contains(fn ($item) => ! $item->bazon_id)) {
            throw new LogicException("Заказ {$order->number} содержит товары без ID Bazon");
        }

        return $this->bazon->createSale([
            'storage_id' => $storageId,
            'source' => config('services.bazon.orders.source'),
            'source_id' => $order->number,
            'reserve' => false,
            'comment' => $order->customer_comment
                ? mb_substr($order->customer_comment, 0, 1000)
                : null,
            'delivery_comment' => $this->deliveryComment($order),
            'source_data' => [
                'order_number' => $order->number,
                'customer_name' => $order->customer_name,
                'customer_phone' => $order->customer_phone,
                'customer_email' => $order->customer_email,
                'delivery_type' => $order->delivery_type,
            ],
            'items' => $order->items->map(fn ($item) => [
                'product_id' => (int) $item->bazon_id,
                'amount' => (int) $item->quantity,
                'cost' => (float) $item->price,
                'storage_id' => $storageId,
            ])->all(),
        ]);
    }

    protected function deliveryComment(Order $order): ?string
    {
        if ($order->delivery_type !== 'delivery') {
            return null;
        }

        return mb_substr(implode(', ', array_filter([
            $order->delivery_company,
            $order->delivery_city,
            $order->delivery_point,
            $order->delivery_address,
        ])), 0, 1000);
    }
}
