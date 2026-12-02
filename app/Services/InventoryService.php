<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function reserve(array $items): array
    {
        $reserved = [];

        foreach ($items as $item) {
            $product = Product::query()->lockForUpdate()->findOrFail($item['product_id']);
            $quantity = (int) $item['quantity'];
            $available = $this->available($product);

            if ($available < $quantity) {
                throw ValidationException::withMessages([
                    'items' => ["Недостаточно товара «{$product->name}» на складе: доступно {$available} шт."],
                ]);
            }

            $product->increment('reserved', $quantity);
            $reserved[] = [$product, $quantity];
        }

        $this->flushCatalogCache();

        return $reserved;
    }

    public function release(Order $order): void
    {
        $order->loadMissing('items');

        foreach ($order->items as $item) {
            if (! $item->product_id) {
                continue;
            }

            $product = Product::query()->lockForUpdate()->find($item->product_id);

            if (! $product) {
                continue;
            }

            $product->update([
                'reserved' => max(0, (float) $product->reserved - $item->quantity),
            ]);
        }

        $this->flushCatalogCache();
    }

    public function complete(Order $order): void
    {
        $order->loadMissing('items');

        foreach ($order->items as $item) {
            if (! $item->product_id) {
                continue;
            }

            $product = Product::query()->lockForUpdate()->find($item->product_id);

            if (! $product) {
                continue;
            }

            $product->update([
                'amount' => max(0, (float) $product->amount - $item->quantity),
                'reserved' => max(0, (float) $product->reserved - $item->quantity),
            ]);
        }

        $this->flushCatalogCache();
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
