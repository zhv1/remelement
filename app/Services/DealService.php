<?php

namespace App\Services;

use App\Models\Deal;
use App\Models\DealItem;
use App\Models\DealPayment;
use App\Models\Product;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Бизнес-логика сделок: резерв склада, оплаты, выдача и отмена.
 *
 * Все операции, меняющие склад или суммы, выполняются в транзакции
 * с блокировкой строки сделки.
 */
class DealService
{
    public function __construct(protected InventoryService $inventory) {}

    /**
     * Создать сделку с позициями.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, array{product_id?: int, quantity?: int, price?: float|string, name?: string}>  $items
     */
    public function create(array $data, array $items = [], ?Carbon $reserveUntil = null): Deal
    {
        return DB::transaction(function () use ($data, $items, $reserveUntil) {
            $deal = Deal::create(array_merge($data, [
                'number' => (string) Str::uuid(),
                'status' => Deal::STATUS_NEW,
            ]));

            foreach ($items as $item) {
                $this->createItem($deal, $item);
            }

            $deal->update(['number' => Deal::generateNumber($deal->id)]);
            $deal->recalculateTotals();
            $deal->logEvent('created', 'Сделка создана', $data['user_id'] ?? null);

            if ($reserveUntil !== null) {
                $deal = $this->changeStatus($deal, Deal::STATUS_RESERVED, $reserveUntil);
            }

            return $deal->fresh(['items', 'payments', 'events']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Deal $deal, array $data): Deal
    {
        return DB::transaction(function () use ($deal, $data) {
            $deal = Deal::query()->lockForUpdate()->findOrFail($deal->id);
            unset($data['status'], $data['number'], $data['total'], $data['paid_total']);

            $deal->fill($data)->save();

            return $deal->fresh(['items', 'payments', 'events']);
        });
    }

    /**
     * Сменить статус сделки с побочными эффектами для склада.
     */
    public function changeStatus(Deal $deal, string $status, ?Carbon $reserveUntil = null): Deal
    {
        return DB::transaction(function () use ($deal, $status, $reserveUntil) {
            $deal = Deal::query()->lockForUpdate()->findOrFail($deal->id);
            $current = $deal->status;

            if ($current === $status) {
                return $deal->fresh(['items', 'payments', 'events']);
            }

            $allowed = Deal::TRANSITIONS[$current] ?? [];

            if (! in_array($status, $allowed, true)) {
                throw ValidationException::withMessages([
                    'status' => sprintf(
                        'Из статуса «%s» нельзя перейти в «%s».',
                        Deal::STATUS_LABELS[$current] ?? $current,
                        Deal::STATUS_LABELS[$status] ?? $status
                    ),
                ]);
            }

            $deal->load('items');

            if ($status === Deal::STATUS_READY && (float) $deal->paid_total + 0.009 < (float) $deal->total) {
                throw ValidationException::withMessages([
                    'status' => 'В статус «Готов к выдаче» можно перевести только полностью оплаченную сделку.',
                ]);
            }

            // Вход в резерв (резерв, оплата или готовность) удерживает склад,
            // если он ещё не был удержан ранее.
            $enteringReserve = in_array($status, Deal::RESERVING_STATUSES, true)
                && ! $deal->hasStockReserved();

            if ($enteringReserve) {
                if ($deal->items->isEmpty()) {
                    throw ValidationException::withMessages([
                        'items' => 'Нельзя зарезервировать сделку без позиций.',
                    ]);
                }

                foreach ($deal->items as $item) {
                    if ($item->product_id) {
                        $this->inventory->reserveProduct((int) $item->product_id, (int) $item->quantity);
                    }
                }

                $deal->stock_reserved_at = now();
                $deal->reserve_until = $deal->reserve_until ?? $reserveUntil ?? now()->addDays(Deal::DEFAULT_RESERVE_DAYS);
            }

            if ($status === Deal::STATUS_ISSUED) {
                if ($deal->hasStockReserved()) {
                    $this->inventory->writeOffItems($deal->items);
                    $deal->stock_reserved_at = null;
                } else {
                    // Сделка оплачена без резерва — списываем только количество.
                    $this->inventory->writeOffItems($deal->items, releaseReserve: false);
                }

                $deal->issued_at = now();
            }

            if ($status === Deal::STATUS_CANCELLED) {
                if ($deal->hasStockReserved()) {
                    $this->inventory->releaseItems($deal->items);
                    $deal->stock_reserved_at = null;
                }

                $deal->cancelled_at = now();
            }

            $deal->status = $status;
            $deal->save();

            // Полностью оплаченная сделка, только что ушедшая в резерв,
            // сразу считается оплаченной.
            if ($status === Deal::STATUS_RESERVED) {
                $deal->syncPaymentStatus();
            }

            $deal->logEvent('status_changed', sprintf(
                'Статус изменён: %s → %s',
                Deal::STATUS_LABELS[$current] ?? $current,
                Deal::STATUS_LABELS[$status] ?? $status
            ), null, ['from' => $current, 'to' => $status]);

            return $deal->fresh(['items', 'payments', 'events']);
        });
    }

    public function reserve(Deal $deal, ?Carbon $until = null): Deal
    {
        return $this->changeStatus($deal, Deal::STATUS_RESERVED, $until);
    }

    public function extendReserve(Deal $deal, Carbon $until): Deal
    {
        return DB::transaction(function () use ($deal, $until) {
            $deal = Deal::query()->lockForUpdate()->findOrFail($deal->id);

            if (! $deal->isReserving()) {
                throw ValidationException::withMessages([
                    'reserve_until' => 'Продлить резерв можно только у сделки в работе.',
                ]);
            }

            $deal->update(['reserve_until' => $until]);
            $deal->logEvent('reserve_extended', 'Срок резерва продлён до '.$until->format('d.m.Y'));

            return $deal->fresh(['items', 'payments', 'events']);
        });
    }

    public function issue(Deal $deal): Deal
    {
        return $this->changeStatus($deal, Deal::STATUS_ISSUED);
    }

    public function cancel(Deal $deal): Deal
    {
        return $this->changeStatus($deal, Deal::STATUS_CANCELLED);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function addPayment(Deal $deal, array $data): DealPayment
    {
        return DB::transaction(function () use ($deal, $data) {
            $deal = Deal::query()->lockForUpdate()->findOrFail($deal->id);

            if ($deal->isTerminal()) {
                throw ValidationException::withMessages([
                    'amount' => 'По закрытой сделке нельзя внести оплату.',
                ]);
            }

            $amount = round((float) ($data['amount'] ?? 0), 2);

            if ($amount <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'Сумма оплаты должна быть больше нуля.',
                ]);
            }

            $method = $data['method'] ?? 'cash';

            if (! array_key_exists($method, Deal::PAYMENT_METHODS)) {
                throw ValidationException::withMessages([
                    'method' => 'Неизвестный способ оплаты.',
                ]);
            }

            return $deal->payments()->create([
                'user_id' => $data['user_id'] ?? auth()->id(),
                'amount' => $amount,
                'method' => $method,
                'comment' => $data['comment'] ?? null,
                'paid_at' => $data['paid_at'] ?? now(),
            ])->fresh();
        });
    }

    public function removePayment(DealPayment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $payment->delete();
        });
    }

    /**
     * @param  array{product_id: int, quantity?: int, price?: float|string, name?: string}  $data
     */
    public function addItem(Deal $deal, array $data): DealItem
    {
        return DB::transaction(function () use ($deal, $data) {
            $deal = Deal::query()->lockForUpdate()->findOrFail($deal->id);

            if ($deal->isTerminal()) {
                throw ValidationException::withMessages([
                    'items' => 'Нельзя добавить позицию в закрытую сделку.',
                ]);
            }

            $item = $this->createItem($deal, $data);
            $deal->syncPaymentStatus();

            return $item->fresh();
        });
    }

    /**
     * @param  array{quantity?: int, price?: float|string}  $data
     */
    public function updateItem(DealItem $item, array $data): DealItem
    {
        return DB::transaction(function () use ($item, $data) {
            $deal = Deal::query()->lockForUpdate()->findOrFail($item->deal_id);

            if ($deal->isTerminal()) {
                throw ValidationException::withMessages([
                    'items' => 'Нельзя изменить позиции закрытой сделки.',
                ]);
            }

            $item = DealItem::query()->lockForUpdate()->findOrFail($item->id);

            $quantity = isset($data['quantity']) ? max(1, (int) $data['quantity']) : (int) $item->quantity;

            if ($deal->hasStockReserved() && $quantity > (int) $item->quantity && $item->product_id) {
                $product = Product::query()->find($item->product_id);
                $available = $product ? $this->inventory->available($product) : 0;
                $delta = $quantity - (int) $item->quantity;

                if ($available < $delta) {
                    throw ValidationException::withMessages([
                        'quantity' => "Недостаточно товара «{$item->name}»: доступно {$available} шт.",
                    ]);
                }
            }

            $item->fill([
                'quantity' => $quantity,
                'price' => isset($data['price']) ? (float) $data['price'] : (float) $item->price,
            ])->save();

            $deal->syncPaymentStatus();

            return $item->fresh();
        });
    }

    public function removeItem(DealItem $item): void
    {
        DB::transaction(function () use ($item) {
            $deal = Deal::query()->lockForUpdate()->findOrFail($item->deal_id);

            if ($deal->isTerminal()) {
                throw ValidationException::withMessages([
                    'items' => 'Нельзя изменить позиции закрытой сделки.',
                ]);
            }

            $item->delete();
            $deal->syncPaymentStatus();
        });
    }

    /**
     * @param  array{product_id: int, quantity?: int, price?: float|string, name?: string}  $data
     */
    protected function createItem(Deal $deal, array $data): DealItem
    {
        $product = Product::query()->findOrFail($data['product_id']);
        $quantity = max(1, (int) ($data['quantity'] ?? 1));
        $price = isset($data['price']) && $data['price'] !== ''
            ? (float) $data['price']
            : (float) $product->price;

        return $deal->items()->create([
            'product_id' => $product->id,
            'bazon_id' => $product->bazon_id,
            'name' => $data['name'] ?? $product->name,
            'price' => $price,
            'quantity' => $quantity,
            'subtotal' => round($price * $quantity, 2),
        ]);
    }
}
