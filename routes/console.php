<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Turns from previous days that were never called become «No asistió»,
// so their consultation charge is removed and their daily account closes.
Schedule::command('cemerog:close-stale-turns')->dailyAt('00:05');

// Then the open accounts with nothing pending go to billing (a forgotten close)
Schedule::command('cemerog:close-finished-accounts')->dailyAt('00:10');

// Studies indicated from Consulta that the patient never did expire after 30 days
Schedule::command('cemerog:expire-indicated-orders')->dailyAt('00:15');
