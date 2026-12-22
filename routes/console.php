<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Scheduled jobs. This app boots with the framework console kernel, so
 * App\Console\Kernel::schedule() is never called — the schedule lives here.
 * Production needs one cron line:  * * * * * php /path/artisan schedule:run
 */
if (config('features.auto_reminders')) {
    Illuminate\Support\Facades\Schedule::command('reminders:employee-work')->hourly()->withoutOverlapping()->onOneServer();
    Illuminate\Support\Facades\Schedule::command('reminders:generate-tasks')->dailyAt('08:00')->withoutOverlapping()->onOneServer();
    Illuminate\Support\Facades\Schedule::command('invoices:generate-due')->dailyAt('08:15')->withoutOverlapping()->onOneServer();
    Illuminate\Support\Facades\Schedule::command('reminders:rentals')->dailyAt('08:30')->withoutOverlapping()->onOneServer();
    Illuminate\Support\Facades\Schedule::command('reminders:contracting')->dailyAt('08:45')->withoutOverlapping()->onOneServer();
}

Illuminate\Support\Facades\Schedule::command('notifications:deliver-devices')->everyMinute()->withoutOverlapping();

Artisan::command('notifications:prepare-device-key', function () {
    $path = \App\Services\EmployeeWebPush::keyPath();
    \Illuminate\Support\Facades\File::ensureDirectoryExists(dirname($path), 0700);
    if (is_file($path)) {
        $this->info('Existing key retained.');
        return;
    }
    $pem = \phpseclib3\Crypt\EC::createKey('secp256r1')->toString('PKCS8');
    $handle = fopen($path, 'xb');
    if (!$handle) { throw new \RuntimeException('Could not create device key.'); }
    chmod($path, 0600);
    fwrite($handle, $pem);
    fclose($handle);
    $this->info('Device notification key created.');
});

// Housekeeping that should always run
Illuminate\Support\Facades\Schedule::command('queue:prune-failed --hours=720')->daily();
Illuminate\Support\Facades\Schedule::command('auth:clear-resets')->everyFifteenMinutes();

// Integration API: re-queue due webhook retries; prune old API logs nightly
Illuminate\Support\Facades\Schedule::command('integration:maintenance --retry-only')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Illuminate\Support\Facades\Schedule::command('integration:maintenance')->dailyAt('03:30')->withoutOverlapping()->onOneServer();
Illuminate\Support\Facades\Schedule::command('integrations:sync-due')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
