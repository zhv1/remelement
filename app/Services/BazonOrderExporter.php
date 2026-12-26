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

        $saleSourceId = (int) config('services.bazon.orders.sale_source_id');
        if ($saleSourceId < 1) {
            throw new LogicException('Для экспорта заказов в Bazon необходимо указать ID источника сделки');
        }

        $order->loadMissing('items');
        if ($order->items->isEmpty()) {
            throw new LogicException("Заказ {$order->number} не содержит товаров");
        }
        if ($order->items->contains(fn ($item) => ! $item->bazon_id)) {
            throw new LogicException("Заказ {$order->number} содержит товары без ID Bazon");
        }

        if ($existing = $this->findExistingSale($order)) {
            return ['document' => $existing, 'existing' => true];
        }

        $payload = [
            'storage_id' => $storageId,
            'sale_source_id' => $saleSourceId,
            'reserve' => false,
            'delivery_comment' => $this->deliveryComment($order),
            'source_data' => array_filter([
                'order_number' => $order->number,
                'customer_name' => $order->customer_name,
                'customer_phone' => $order->customer_phone,
                'customer_email' => $order->customer_email,
                'delivery_type' => $order->delivery_type,
                'delivery_company' => $order->delivery_company,
                'delivery_city' => $order->delivery_city,
                'delivery_point' => $order->delivery_point,
                'delivery_address' => $order->delivery_address,
            ], fn ($value) => $value !== null),
            'items' => $order->items->map(fn ($item) => [
                'product_id' => (int) $item->bazon_id,
                'amount' => (int) $item->quantity,
                'cost' => (float) $item->price,
                'storage_id' => $storageId,
            ])->all(),
        ];

        $comment = $order->customer_comment;
        if ($deliveryDetails = $this->deliveryDetails($order)) {
            $comment = trim(($comment ? $comment."\n" : '').'Доставка: '.$deliveryDetails);
        }

        if ($comment) {
            $payload['comment'] = mb_substr($comment, 0, 1000);
        }

        return $this->bazon->createSale($payload);
    }

    public function findExistingSale(Order $order): ?array
    {
        $offset = 0;
        $limit = 500;
        $saleSourceId = (int) config('services.bazon.orders.sale_source_id');
        $deliveryComment = $this->deliveryComment($order);
        $filters = ['delivery_comment' => $deliveryComment];

        if ($order->created_at) {
            $filters['min_created_at'] = $order->created_at->copy()->utc()->subMinute()->format('Y-m-d\TH:i:s');
        }

        do {
            $data = $this->bazon->getSaleDocuments($offset, $limit, $filters);
            $documents = $data['documents'] ?? [];

            foreach ($documents as $document) {
                if ((int) ($document['sale_source_id'] ?? 0) === $saleSourceId
                    && ($document['delivery_comment'] ?? null) === $deliveryComment
                    && (int) ($document['id'] ?? 0) > 0) {
                    return $document;
                }
            }

            $offset += $limit;
            $found = (int) ($data['found'] ?? 0);
        } while ($documents !== [] && $offset < $found);

        return null;
    }

    protected function deliveryComment(Order $order): string
    {
        return "remelems.ru:{$order->number}";
    }

    protected function deliveryDetails(Order $order): ?string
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
