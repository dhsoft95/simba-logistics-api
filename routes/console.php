<?php
// routes/console.php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Schedule webhook job dispatcher every 5 minutes
Schedule::command('webhooks:send --minutes=6')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->runInBackground()
    ->onSuccess(function () {
        \Log::info('Webhook dispatcher completed successfully');
    })
    ->onFailure(function () {
        \Log::error('Webhook dispatcher failed');
    });

// Weekly cache cleanup
Schedule::command('webhooks:send --reset')
    ->dailyAt('02:00')
    ->sundays();

// Monitor webhook queue health
Schedule::call(function () {
    $queueSize = \DB::table('jobs')->where('queue', 'webhooks')->count();
    $failedJobs = \DB::table('failed_jobs')->where('queue', 'webhooks')->count();

    \Log::info('Webhook queue health check', [
        'pending_jobs' => $queueSize,
        'failed_jobs' => $failedJobs
    ]);

    if ($failedJobs > 10) {
        \Log::error('Too many failed webhook jobs', ['count' => $failedJobs]);
    }
})->hourly();
