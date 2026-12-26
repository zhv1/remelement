<?php

namespace App\Jobs;

use App\Models\Order;
use App\Services\BazonOrderExporter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;
use UnexpectedValueException;

class ExportOrderToBazon implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public int $orderId) {}

    public function handle(BazonOrderExporter $exporter): void
    {
        $order = DB::transaction(function (): ?Order {
            $order = Order::query()->lockForUpdate()->find($this->orderId);

            if (! $order
                || $order->status !== Order::STATUS_COMPLETED
                || ! in_array($order->bazon_export_status, [Order::BAZON_EXPORT_PENDING, Order::BAZON_EXPORT_FAILED], true)) {
                return null;
            }

            $order->update([
                'bazon_export_status' => Order::BAZON_EXPORT_PROCESSING,
                'bazon_export_attempts' => $order->bazon_export_attempts + 1,
                'bazon_export_error' => null,
            ]);

            return $order->fresh('items');
        });

        if (! $order) {
            return;
        }

        try {
            $result = $exporter->export($order);
            $saleId = (int) ($result['document']['id'] ?? 0);

            if ($saleId < 1) {
                throw new UnexpectedValueException('Bazon saleCreate: отсутствует ID созданной сделки');
            }

            Order::query()->whereKey($order->id)->update([
                'bazon_export_status' => Order::BAZON_EXPORT_EXPORTED,
                'bazon_sale_id' => $saleId,
                'bazon_exported_at' => now(),
                'bazon_export_error' => null,
            ]);
        } catch (Throwable $exception) {
            Order::query()
                ->whereKey($order->id)
                ->where('bazon_export_status', Order::BAZON_EXPORT_PROCESSING)
                ->update([
                    'bazon_export_status' => Order::BAZON_EXPORT_FAILED,
                    'bazon_export_error' => mb_substr($exception->getMessage(), 0, 1000),
                ]);

            Log::error('Не удалось экспортировать заказ в Bazon', [
                'order_id' => $order->id,
                'exception' => $exception::class,
            ]);
        }
    }
}
