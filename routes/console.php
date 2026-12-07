<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Инкрементальные обновления каждые 30 минут; полная сверка каждую ночь.
// На сервере достаточно одной cron-записи: * * * * * php /path/to/artisan schedule:run
Schedule::command('bazon:sync-products --incremental')
    ->everyThirtyMinutes()
    ->createMutexNameUsing('framework/schedule-bazon-products-sync')
    ->withoutOverlapping(120);

Schedule::command('bazon:sync-products')
    ->dailyAt('03:17')
    ->timezone('Asia/Novosibirsk')
    ->createMutexNameUsing('framework/schedule-bazon-products-sync')
    ->withoutOverlapping(120);
