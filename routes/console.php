<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('monitors:check')->everyMinute()->withoutOverlapping(5);

// These only collect data. The one message about it goes out in the morning, from notifications:digest.
Schedule::command('domain:check')->dailyAt('03:17')->runInBackground();
Schedule::command('ssl:check')->dailyAt('03:47')->runInBackground();
Schedule::command('notifications:digest')->everyFifteenMinutes()->withoutOverlapping(30)->runInBackground();

Schedule::command('logs:cleanup')->dailyAt('02:10');
Schedule::command('monitor-history:cleanup')->dailyAt('02:20');
Schedule::command('monitor-history:cleanup --vacuum')->weeklyOn(0, '02:40');
Schedule::command('ip:unban --expired')->dailyAt('02:50');

// For hosting without a queue worker. It waits a little for the follow-up checks of failing monitors.
Schedule::command('queue:work --stop-when-empty-for=8 --sleep=1 --max-time=50')->everyMinute()->withoutOverlapping(5);
