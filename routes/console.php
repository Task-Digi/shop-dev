<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

// The order scans can arrive by email at any time. Files already read are skipped.
Schedule::command('orders:import')
    ->everyThirtyMinutes()
    ->withoutOverlapping(60);
