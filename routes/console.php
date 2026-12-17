<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Cek tiket yang belum direspon melewati SLA, tiap menit (butuh cron `schedule:run` di server)
\Illuminate\Support\Facades\Schedule::command('tickets:sla-reminders')->everyMinute()->withoutOverlapping();
