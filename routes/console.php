<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * The relays, every minute, one command per owning connection.
 *
 * Without this a certificate is issued only when a human types a command: the
 * enrollment relay publishes the finished enrollment, and Certification answers it in
 * the same run. A trainee who finishes a course and sees no certificate is the bug
 * this schedule prevents.
 *
 * withoutOverlapping stops a slow relay from stacking: a run that takes longer than a
 * minute is retried on the next tick, not started a second time beside itself.
 */
Schedule::command('catalog:outbox:relay')->everyMinute()->withoutOverlapping();
Schedule::command('outbox:relay')->everyMinute()->withoutOverlapping();
Schedule::command('trainee:outbox:relay')->everyMinute()->withoutOverlapping();
Schedule::command('certification:outbox:relay')->everyMinute()->withoutOverlapping();
Schedule::command('vakproef:outbox:relay')->everyMinute()->withoutOverlapping();
