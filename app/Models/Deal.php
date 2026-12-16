<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Deal extends Model
{
    public const STATUS_NEW = 'new';

    public const STATUS_RESERVED = 'reserved';

    public const STATUS_PAID = 'paid';

    public const STATUS_READY = 'ready';

    public const STATUS_ISSUED = 'issued';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_NEW,
        self::STATUS_RESERVED,
        self::STATUS_PAID,
        self::STATUS_READY,
        self::STATUS_ISSUED,
        self::STATUS_CANCELLED,
    ];

    /** Сделки, которые ещё не закрыты (видны во вкладке «В работе»). */
    public const ACTIVE_STATUSES = [
        self::STATUS_NEW,
        self::STATUS_RESERVED,
        self::STATUS_PAID,
        self::STATUS_READY,
    ];

    /** В этих статусах товары сделки удерживают складской резерв. */
    public const RESERVING_STATUSES = [
        self::STATUS_RESERVED,
        self::STATUS_PAID,
        self::STATUS_READY,
    ];

    public const TERMINAL_STATUSES = [
        self::STATUS_ISSUED,
        self::STATUS_CANCELLED,
    ];

    /** Допустимые переходы между статусами. */
    public const TRANSITIONS = [
        self::STATUS_NEW => [self::STATUS_RESERVED, self::STATUS_CANCELLED],
        self::STATUS_RESERVED => [self::STATUS_PAID, self::STATUS_READY, self::STATUS_ISSUED, self::STATUS_CANCELLED],
        self::STATUS_PAID => [self::STATUS_RESERVED, self::STATUS_READY, self::STATUS_ISSUED, self::STATUS_CANCELLED],
        self::STATUS_READY => [self::STATUS_PAID, self::STATUS_ISSUED, self::STATUS_CANCELLED],
        self::STATUS_ISSUED => [],
        self::STATUS_CANCELLED => [],
    ];

    public const STATUS_LABELS = [
        self::STATUS_NEW => 'Новая',
        self::STATUS_RESERVED => 'Резерв',
        self::STATUS_PAID => 'Оплачено',
        self::STATUS_READY => 'Готов к выдаче',
        self::STATUS_ISSUED => 'Выдан',
        self::STATUS_CANCELLED => 'Отменён',
    ];

    public const PAYMENT_UNPAID = 'unpaid';

    public const PAYMENT_PARTIAL = 'partial';

    public const PAYMENT_PAID = 'paid';

    public const PAYMENT_OVERPAID = 'overpaid';

    public const PAYMENT_LABELS = [
        self::PAYMENT_UNPAID => 'Не оплачено',
        self::PAYMENT_PARTIAL => 'Частично оплачено',
        self::PAYMENT_PAID => 'Оплачено',
        self::PAYMENT_OVERPAID => 'Переплата',
    ];

    public const PAYMENT_METHODS = [
        'cash' => 'Наличные',
        'card' => 'Карта',
        'transfer' => 'Перевод',
        'account' => 'Безналичный расчёт',
    ];

    /** Срок резерва по умолчанию, дней. */
    public const DEFAULT_RESERVE_DAYS = 7;

    protected $fillable = [
        'user_id', 'order_id', 'number',
        'client_name', 'client_phone', 'client_email',
        'storage', 'delivery_comment', 'comment',
        'source', 'responsible', 'status',
        'total', 'paid_total', 'reserve_until',
        'issued_at', 'cancelled_at', 'external_id',
    ];

    protected $casts = [
        'total' => 'decimal:2',
        'paid_total' => 'decimal:2',
        'reserve_until' => 'date',
        'stock_reserved_at' => 'datetime',
        'issued_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    protected $appends = [
        'balance',
        'payment_state',
        'payment_state_label',
        'status_label',
        'is_overdue',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function items()
    {
        return $this->hasMany(DealItem::class);
    }

    public function payments()
    {
        return $this->hasMany(DealPayment::class)->latest('paid_at');
    }

    public function events()
    {
        return $this->hasMany(DealEvent::class)->latest();
    }

    public function scopeActive($query)
    {
        return $query->whereIn('status', self::ACTIVE_STATUSES);
    }

    public function scopeIssued($query)
    {
        return $query->where('status', self::STATUS_ISSUED);
    }

    public function scopeCancelled($query)
    {
        return $query->where('status', self::STATUS_CANCELLED);
    }

    /** Сделки с истёкшим сроком резерва. */
    public function scopeOverdue($query)
    {
        return $query
            ->whereIn('status', [self::STATUS_NEW, self::STATUS_RESERVED])
            ->whereNotNull('reserve_until')
            ->whereDate('reserve_until', '<', today());
    }

    /**
     * Сделка реально удерживает склад (резерв был создан).
     */
    public function hasStockReserved(): bool
    {
        return $this->stock_reserved_at !== null;
    }

    public function isReserving(): bool
    {
        return $this->hasStockReserved()
            && in_array($this->status, self::RESERVING_STATUSES, true);
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE_STATUSES, true);
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, self::TERMINAL_STATUSES, true);
    }

    public function getBalanceAttribute(): float
    {
        return round((float) $this->total - (float) $this->paid_total, 2);
    }

    public function getPaymentStateAttribute(): string
    {
        $total = (float) $this->total;
        $paid = (float) $this->paid_total;

        if ($paid <= 0) {
            return self::PAYMENT_UNPAID;
        }

        if ($total > 0 && $paid > $total + 0.009) {
            return self::PAYMENT_OVERPAID;
        }

        if ($total > 0 && $paid >= $total - 0.009) {
            return self::PAYMENT_PAID;
        }

        return self::PAYMENT_PARTIAL;
    }

    public function getPaymentStateLabelAttribute(): string
    {
        return self::PAYMENT_LABELS[$this->payment_state] ?? $this->payment_state;
    }

    public function getStatusLabelAttribute(): string
    {
        if ($this->is_overdue) {
            return 'Срок истёк';
        }

        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function getIsOverdueAttribute(): bool
    {
        if (! $this->reserve_until) {
            return false;
        }

        if (! in_array($this->status, [self::STATUS_NEW, self::STATUS_RESERVED], true)) {
            return false;
        }

        return $this->reserve_until->lt(today());
    }

    /** Пересчитать суммы по позициям и платежам. */
    public function recalculateTotals(): void
    {
        $this->forceFill([
            'total' => round((float) $this->items()->sum('subtotal'), 2),
            'paid_total' => round((float) $this->payments()->sum('amount'), 2),
        ])->saveQuietly();
    }

    /**
     * Синхронизировать статус с состоянием оплаты:
     * полная оплата переводит сделку в «Оплачено», возврат оплаты — обратно в «Резерв».
     */
    public function syncPaymentStatus(?int $userId = null): void
    {
        if ($this->isTerminal()) {
            return;
        }

        $total = (float) $this->total;
        $paid = (float) $this->paid_total;

        if ($total <= 0) {
            return;
        }

        if ($paid >= $total - 0.009 && $this->status === self::STATUS_RESERVED) {
            $this->update(['status' => self::STATUS_PAID]);
            $this->logEvent('payment', 'Сделка оплачена полностью', $userId);
        } elseif ($paid < $total - 0.009 && $this->status === self::STATUS_PAID) {
            $this->update(['status' => self::STATUS_RESERVED]);
            $this->logEvent('payment', 'Оплата неполная — сделка возвращена в резерв', $userId);
        }
    }

    public static function generateNumber(int $id): string
    {
        return 'DEAL-'.str_pad((string) $id, 5, '0', STR_PAD_LEFT);
    }

    public function logEvent(string $type, string $message, ?int $userId = null, array $meta = []): DealEvent
    {
        return $this->events()->create([
            'user_id' => $userId ?? auth()->id(),
            'type' => $type,
            'message' => $message,
            'meta' => $meta ?: null,
        ]);
    }
}
