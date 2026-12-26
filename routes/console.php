<?php

use App\Services\DeliveryAssignment;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('stories:prune')->hourly();

Schedule::call(fn () => app(DeliveryAssignment::class)->retryWaiting())
    ->name('delivery-retry')->everyMinute()->withoutOverlapping(5);
