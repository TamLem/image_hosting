<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('image-service:cleanup-uploads')->everyTenMinutes();
Schedule::command('image-service:process-assets --limit=5')->everyMinute();
