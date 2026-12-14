<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// slow-paced games: play on for anyone whose time has run out (needs the scheduler: `* * * * * php artisan schedule:run`)
Schedule::command('holdfast:async-tick')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('gauntlet:table-tick')->everyMinute()->withoutOverlapping();
