<?php

use Illuminate\Support\Facades\Schedule;

// Pages never wait for NASA: stored data is always served, and only this job refreshes it
// (new months are published by NASA POWER with a delay of a few weeks).
// Run the scheduler with `php artisan schedule:work` or a cron entry calling `php artisan schedule:run`.
Schedule::command('climate:sync')->monthly()->withoutOverlapping();
