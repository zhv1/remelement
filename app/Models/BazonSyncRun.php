<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BazonSyncRun extends Model
{
    public const STATUS_RUNNING = 'running';

    public const STATUS_SUCCEEDED = 'succeeded';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'type', 'status', 'started_at', 'finished_at',
        'window_started_at', 'window_ended_at',
        'donors_total', 'products_total', 'archived_total', 'hidden_total', 'error',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'window_started_at' => 'datetime',
        'window_ended_at' => 'datetime',
    ];
}
