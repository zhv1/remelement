<?php

namespace App\Jobs;

use App\Models\Order;
use App\Services\BazonOrderExporter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Throwable;

class ExportBazonOrder implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 90;

    public function __construct(public int $orderId) {}

    public function handle(BazonOrderExporter $exporter): void
    {
        $lock = Cache::lock("bazon-order-export-{$this->orderId}", 300);
        if (! $lock->get()) {
            return;
        }

        try {
            $order = Order::with('items')->find($this->orderId);
            if (! $order || $order->bazon_export_status !== Order::BAZON_EXPORT_PENDING) {
                return;
            }

            if ($order->bazon_document_id) {
                $order->update([
                    'bazon_export_status' => Order::BAZON_EXPORT_NEEDS_REVIEW,
                    'bazon_export_error' => 'У заказа уже есть ID документа Bazon; создание повторной сделки запрещено',
                ]);

                return;
            }

            $order->update([
                'bazon_export_status' => Order::BAZON_EXPORT_PROCESSING,
                'bazon_export_attempts' => $order->bazon_export_attempts + 1,
                'bazon_export_error' => null,
            ]);

            try {
                $result = $exporter->export($order);
            } catch (Throwable $exception) {
                $order->update([
                    'bazon_export_status' => Order::BAZON_EXPORT_NEEDS_REVIEW,
                    'bazon_export_error' => mb_substr($exception->getMessage(), 0, 10000),
                ]);
                report($exception);

                return;
            }

            $documentId = (int) ($result['document']['id'] ?? 0);
            if ($documentId) {
                $order->update(['bazon_document_id' => $documentId]);
            }

            $reservation = $result['reservation'] ?? null;
            $reserveConfirmed = is_array($reservation)
                && ($reservation['reserved'] ?? false) === true
                && empty($reservation['items_errors']);

            if (! $documentId || ! empty($result['items_errors']) || ! $reserveConfirmed) {
                $order->update([
                    'bazon_export_status' => Order::BAZON_EXPORT_NEEDS_REVIEW,
                    'bazon_export_error' => 'Bazon не подтвердил создание сделки и полный резерв; требуется ручная сверка',
                ]);

                return;
            }

            $order->update([
                'bazon_export_status' => Order::BAZON_EXPORT_RESERVED,
                'bazon_exported_at' => now(),
                'bazon_export_error' => null,
            ]);
        } finally {
            $lock->release();
        }
    }
}
