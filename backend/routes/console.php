<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Clôture des tours de bulle échus. Sans danger si rejoué ; une consultation de la bulle clôture aussi à la demande.
Schedule::command('bubbles:close-due')->everyFiveMinutes()->withoutOverlapping();

// Rappels push, une fois par jour à 9 h (Africa/Abidjan)
Schedule::command('reminders:send')->dailyAt('09:00');
