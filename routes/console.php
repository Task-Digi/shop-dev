<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

// The order scans arrive by email in the morning. Files already read are skipped.
Schedule::command('orders:import')
    ->everyThirtyMinutes()
    ->timezone('Europe/Oslo')
    ->between('6:00', '12:00')
    ->withoutOverlapping(60);
