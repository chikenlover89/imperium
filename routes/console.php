<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Prune sensor readings older than 30 days every day at midnight
Schedule::command('model:prune')->daily();

// Check once/repeating scheduled events every minute
Schedule::call(fn () => app(\App\Services\EventService::class)->checkScheduledEvents())->everyMinute();

// Read the dial thermometer through the IP Webcam camera
Schedule::command('gauge:read')->everyThreeMinutes()->withoutOverlapping();

// Mark devices offline if no data received recently.
// Water sensors report rarely (only on state change / heartbeat), so they get a 24h grace period.
Schedule::call(function () {
    \App\Models\Device::where('is_online', true)
        ->where('type', \App\Models\Device::TYPE_WATER_SENSOR)
        ->where('last_seen_at', '<', now()->subHours(24))
        ->update(['is_online' => false]);

    \App\Models\Device::where('is_online', true)
        ->where('type', '!=', \App\Models\Device::TYPE_WATER_SENSOR)
        ->where('last_seen_at', '<', now()->subMinutes(40))
        ->update(['is_online' => false]);
})->everyMinute();
