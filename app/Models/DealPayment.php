<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DealPayment extends Model
{
    protected $fillable = [
        'deal_id', 'user_id', 'amount', 'method', 'comment', 'paid_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'paid_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::created(function (DealPayment $payment) {
            $deal = $payment->deal;
            if (! $deal) {
                return;
            }

            $deal->recalculateTotals();
            $deal->logEvent('payment', sprintf(
                'Внесена оплата %s ₽ (%s)',
                number_format((float) $payment->amount, 2, ',', ' '),
                Deal::PAYMENT_METHODS[$payment->method] ?? $payment->method
            ), $payment->user_id, ['payment_id' => $payment->id]);
            $deal->syncPaymentStatus($payment->user_id);
        });

        static::deleted(function (DealPayment $payment) {
            $deal = $payment->deal;
            if (! $deal) {
                return;
            }

            $deal->recalculateTotals();
            $deal->logEvent('payment', sprintf(
                'Отменена оплата %s ₽',
                number_format((float) $payment->amount, 2, ',', ' ')
            ), null, ['payment_id' => $payment->id]);
            $deal->syncPaymentStatus();
        });
    }

    public function deal()
    {
        return $this->belongsTo(Deal::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
