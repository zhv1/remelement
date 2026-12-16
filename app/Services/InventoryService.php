<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    /**
     * Зарезервировать товары под заказ (вход: product_id + quantity).
     *
     * @return array<int, array{0: Product, 1: int}>
     */
    public function reserve(array $items): array
    {
        $reserved = [];

        foreach ($items as $item) {
            $product = $this->reserveProduct((int) $item['product_id'], (int) $item['quantity']);
            $reserved[] = [$product, (int) $item['quantity']];
        }

        return $reserved;
    }

    /**
     * Зарезервировать указанное количество товара.
     */
    public function reserveProduct(int $productId, int $quantity): Product
    {
        $product = Product::query()->lockForUpdate()->findOrFail($productId);
        $available = $this->available($product);

        if ($available < $quantity) {
            throw ValidationException::withMessages([
                'items' => ["Недостаточно товара «{$product->name}» на складе: доступно {$available} шт."],
            ]);
        }

        $product->increment('reserved', $quantity);
        $this->flushCatalogCache();

        return $product->refresh();
    }

    /**
     * Снять резерв с товара.
     */
    public function releaseProduct(int $productId, int $quantity): void
    {
        $product = Product::query()->lockForUpdate()->find($productId);

        if (! $product) {
            return;
        }

        $product->update([
            'reserved' => max(0, (float) $product->reserved - $quantity),
        ]);

        $this->flushCatalogCache();
    }

    /**
     * Списать товар со склада вместе с его резервом.
     */
    public function writeOffProduct(int $productId, int $quantity, bool $releaseReserve = true): void
    {
        $product = Product::query()->lockForUpdate()->find($productId);

        if (! $product) {
            return;
        }

        $product->update([
            'amount' => max(0, (float) $product->amount - $quantity),
            'reserved' => $releaseReserve
                ? max(0, (float) $product->reserved - $quantity)
                : (float) $product->reserved,
        ]);

        $this->flushCatalogCache();
    }

    /**
     * Снять резерв по коллекции позиций (OrderItem, DealItem и т. п.).
     */
    public function releaseItems(iterable $items): void
    {
        foreach ($items as $item) {
            if (! $item->product_id) {
                continue;
            }

            $this->releaseProduct((int) $item->product_id, (int) $item->quantity);
        }
    }

    /**
     * Списать склад по коллекции позиций (OrderItem, DealItem и т. п.).
     */
    public function writeOffItems(iterable $items, bool $releaseReserve = true): void
    {
        foreach ($items as $item) {
            if (! $item->product_id) {
                continue;
            }

            $this->writeOffProduct((int) $item->product_id, (int) $item->quantity, $releaseReserve);
        }
    }

    public function release(Order $order): void
    {
        $order->loadMissing('items');
        $this->releaseItems($order->items);
    }

    public function complete(Order $order): void
    {
        $order->loadMissing('items');
        $this->writeOffItems($order->items);
    }

    public function available(Product $product): float
    {
        return max(0, (float) $product->amount - (float) $product->reserved);
    }

    protected function flushCatalogCache(): void
    {
        Cache::forget('catalog_categories');
        Cache::forget('catalog_partnames_v3');
        Cache::forget('home_stats');
        Cache::forget('sitemap_xml');
    }
}
