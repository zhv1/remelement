<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DealEvent extends Model
{
    protected $fillable = [
        'deal_id', 'user_id', 'type', 'message', 'meta',
    ];

    protected $casts = [
        'meta' => 'array',
    ];

    public function deal()
    {
        return $this->belongsTo(Deal::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
