<?php

namespace App\Models;

use App\Services\InventoryService;
use Illuminate\Database\Eloquent\Model;
use Throwable;

class DealItem extends Model
{
    protected $fillable = [
        'deal_id', 'product_id', 'bazon_id', 'name',
        'price', 'quantity', 'subtotal',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'quantity' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (DealItem $item) {
            $item->subtotal = round((float) $item->price * (int) $item->quantity, 2);
        });

        static::created(function (DealItem $item) {
            $deal = $item->deal;
            if (! $deal) {
                return;
            }

            if ($deal->hasStockReserved() && $item->product_id) {
                try {
                    app(InventoryService::class)->reserveProduct((int) $item->product_id, (int) $item->quantity);
                } catch (Throwable $e) {
                    // Не оставляем позицию без резерва, если склад не позволил его создать.
                    $item->deleteQuietly();
                    throw $e;
                }
            }

            $deal->recalculateTotals();
            $deal->logEvent('item_added', "Добавлена позиция «{$item->name}» × {$item->quantity}", null, [
                'item_id' => $item->id,
            ]);
        });

        static::updated(function (DealItem $item) {
            $deal = $item->deal;
            if (! $deal) {
                return;
            }

            if ($deal->hasStockReserved() && $item->wasChanged('quantity') && $item->product_id) {
                $delta = (int) $item->quantity - (int) $item->getOriginal('quantity');
                $inventory = app(InventoryService::class);

                if ($delta > 0) {
                    $inventory->reserveProduct((int) $item->product_id, $delta);
                    $deal->logEvent('item_updated', "Увеличено количество «{$item->name}» на {$delta}", null, ['item_id' => $item->id]);
                } elseif ($delta < 0) {
                    $inventory->releaseProduct((int) $item->product_id, abs($delta));
                    $deal->logEvent('item_updated', "Уменьшено количество «{$item->name}» на ".abs($delta), null, ['item_id' => $item->id]);
                }
            }

            $deal->recalculateTotals();
        });

        static::deleted(function (DealItem $item) {
            $deal = $item->deal;
            if (! $deal) {
                return;
            }

            if ($deal->hasStockReserved() && $item->product_id) {
                app(InventoryService::class)->releaseProduct((int) $item->product_id, (int) $item->quantity);
            }

            $deal->recalculateTotals();
            $deal->logEvent('item_removed', "Удалена позиция «{$item->name}»", null, [
                'item_id' => $item->id,
            ]);
        });
    }

    public function deal()
    {
        return $this->belongsTo(Deal::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
