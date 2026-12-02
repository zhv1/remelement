<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public function __construct(protected InventoryService $inventory) {}

    public function update(Order $order, array $attributes): Order
    {
        return DB::transaction(function () use ($order, $attributes) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            $currentStatus = $order->status;
            $newStatus = $attributes['status'] ?? $currentStatus;

            $this->validateTransition($currentStatus, $newStatus);

            if ($currentStatus !== $newStatus && $order->hasActiveReservation()) {
                match ($newStatus) {
                    Order::STATUS_COMPLETED => $this->inventory->complete($order),
                    Order::STATUS_CANCELLED => $this->inventory->release($order),
                    default => null,
                };
            }

            $order->fill($attributes)->save();

            return $order->fresh('items');
        });
    }

    public function changeStatus(Order $order, string $status): Order
    {
        return $this->update($order, ['status' => $status]);
    }

    protected function validateTransition(string $currentStatus, string $newStatus): void
    {
        if (! in_array($newStatus, Order::STATUSES, true)) {
            throw ValidationException::withMessages(['status' => 'Неизвестный статус заказа.']);
        }

        if ($currentStatus !== $newStatus && in_array($currentStatus, Order::TERMINAL_STATUSES, true)) {
            throw ValidationException::withMessages([
                'status' => 'Выполненный или отменённый заказ нельзя вернуть в работу.',
            ]);
        }
    }
}
