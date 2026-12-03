<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Keep signals and daily XAUUSD news synchronized every five minutes.
Schedule::command('forex:scan')->everyFiveMinutes()->withoutOverlapping();

// Track active signals and fire Telegram milestone alerts.
Schedule::command('forex:track-signals')->everyFiveMinutes()->withoutOverlapping();

// Let EA bots settle open paper trades and take new entries every minute.
Schedule::command('forex:ea-run')->everyMinute()->withoutOverlapping();
