<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('image-service:cleanup-uploads')->everyTenMinutes();
Schedule::command('queue:work --stop-when-empty --max-jobs=5 --max-time=25')->everyMinute()->withoutOverlapping();
