<?php

use App\Jobs\DeliverWorkflowNotifications;
use App\Jobs\RetryBusinessGeocoding;
use App\Models\UserActivity;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('saved-searches:send-alerts')->daily()->withoutOverlapping()->onOneServer()->runInBackground();
Schedule::job(new RetryBusinessGeocoding)->everyFifteenMinutes()->onOneServer();
Schedule::job(new DeliverWorkflowNotifications)->everyMinute()->onOneServer();
Schedule::call(fn () => UserActivity::query()->where('created_at', '<', now()->subDays(90))->delete())
    ->name('prune-user-activities')->daily()->withoutOverlapping();
