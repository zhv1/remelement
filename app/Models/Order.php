<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    public const STATUS_NEW = 'new';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_READY = 'ready';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_NEW,
        self::STATUS_PROCESSING,
        self::STATUS_READY,
        self::STATUS_COMPLETED,
        self::STATUS_CANCELLED,
    ];

    public const ACTIVE_STATUSES = [
        self::STATUS_NEW,
        self::STATUS_PROCESSING,
        self::STATUS_READY,
    ];

    public const TERMINAL_STATUSES = [
        self::STATUS_COMPLETED,
        self::STATUS_CANCELLED,
    ];

    public const BAZON_EXPORT_NOT_REQUESTED = 'not_requested';

    public const BAZON_EXPORT_PENDING = 'pending';

    public const BAZON_EXPORT_PROCESSING = 'processing';

    public const BAZON_EXPORT_EXPORTED = 'exported';

    public const BAZON_EXPORT_FAILED = 'failed';

    public const BAZON_EXPORT_UNFINISHED_STATUSES = [
        self::BAZON_EXPORT_PENDING,
        self::BAZON_EXPORT_PROCESSING,
        self::BAZON_EXPORT_FAILED,
    ];

    public const BAZON_EXPORT_STATUS_LABELS = [
        self::BAZON_EXPORT_NOT_REQUESTED => 'Не запрошен',
        self::BAZON_EXPORT_PENDING => 'Ожидает отправки',
        self::BAZON_EXPORT_PROCESSING => 'Отправляется',
        self::BAZON_EXPORT_EXPORTED => 'Передан',
        self::BAZON_EXPORT_FAILED => 'Ошибка',
    ];

    protected $fillable = [
        'user_id', 'number', 'customer_name', 'customer_lastname', 'customer_middlename',
        'customer_phone', 'customer_email',
        'customer_comment', 'delivery_type', 'delivery_address',
        'delivery_company', 'delivery_city', 'delivery_point', 'delivery_cost',
        'total', 'status', 'email_sent',
        'bazon_export_status', 'bazon_sale_id', 'bazon_exported_at',
        'bazon_export_attempts', 'bazon_export_error',
    ];

    protected $casts = [
        'total' => 'decimal:2',
        'delivery_cost' => 'decimal:2',
        'email_sent' => 'boolean',
        'bazon_sale_id' => 'integer',
        'bazon_exported_at' => 'datetime',
        'bazon_export_attempts' => 'integer',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function hasActiveReservation(): bool
    {
        return in_array($this->status, self::ACTIVE_STATUSES, true);
    }

    public static function generateNumber(int $id): string
    {
        return 'ORD-'.str_pad($id, 5, '0', STR_PAD_LEFT);
    }
}
