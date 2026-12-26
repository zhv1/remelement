<?php

namespace App\Services;

use App\Jobs\ExportOrderToBazon;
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

            if ($currentStatus !== Order::STATUS_COMPLETED
                && $newStatus === Order::STATUS_COMPLETED
                && config('services.bazon.orders.enabled')) {
                $order->update(['bazon_export_status' => Order::BAZON_EXPORT_PENDING]);
                ExportOrderToBazon::dispatch($order->id)->afterCommit();
            }

            return $order->fresh('items');
        });
    }

    public function retryBazonExport(Order $order): Order
    {
        return DB::transaction(function () use ($order) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);

            if (! config('services.bazon.orders.enabled')) {
                throw ValidationException::withMessages([
                    'bazon_export_status' => 'Экспорт заказов в Bazon отключён.',
                ]);
            }

            if ($order->status !== Order::STATUS_COMPLETED
                || $order->bazon_export_status !== Order::BAZON_EXPORT_FAILED) {
                throw ValidationException::withMessages([
                    'bazon_export_status' => 'Повторно можно отправить только выполненный заказ с ошибкой экспорта.',
                ]);
            }

            $order->update([
                'bazon_export_status' => Order::BAZON_EXPORT_PENDING,
                'bazon_export_error' => null,
            ]);

            ExportOrderToBazon::dispatch($order->id)->afterCommit();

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
