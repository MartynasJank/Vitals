<?php

use App\Models\CowrieLogin;
use App\Models\NginxHit;
use App\Models\ResourceSnapshot;
use App\Models\SiteCheck;
use App\Models\SshAttempt;
use Illuminate\Support\Facades\Schedule;

Schedule::call(fn () => cache()->put('vitals_scheduler_last_run', time(), 3600))
    ->everyMinute()
    ->name('vitals:heartbeat');

Schedule::command('vitals:refresh-threat-details')->everyMinute()->withoutOverlapping(60)->runInBackground();

Schedule::command('vitals:refresh-threat-intel')->everyMinute()->withoutOverlapping(60)->runInBackground();

Schedule::command('vitals:snapshot')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('vitals:check-sites')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('vitals:parse-nginx-logs')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('vitals:parse-ssh-logs')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('vitals:parse-cowrie-logs')->hourly()->withoutOverlapping();
Schedule::command('malware:scan-downloads')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('malware:fetch-vt')->everyThirtyMinutes()->withoutOverlapping()->runInBackground();

Schedule::call(fn () => SshAttempt::where('timestamp', '<', now()->subDays(90))->delete())
    ->daily()
    ->name('cleanup:ssh-attempts');

Schedule::call(fn () => NginxHit::where('timestamp', '<', now()->subDays(90))->delete())
    ->daily()
    ->name('cleanup:nginx-hits');

Schedule::call(fn () => ResourceSnapshot::where('recorded_at', '<', now()->subDays(7))->delete())
    ->daily()
    ->name('cleanup:snapshots');

Schedule::call(fn () => SiteCheck::where('checked_at', '<', now()->subDays(30))->delete())
    ->daily()
    ->name('cleanup:site-checks');

Schedule::call(fn () => CowrieLogin::where('is_success', false)->where('timestamp', '<', now()->subDays(30))->delete())
    ->daily()
    ->name('cleanup:cowrie-logins');
