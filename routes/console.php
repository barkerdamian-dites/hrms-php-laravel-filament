<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('employment-actions:process')->dailyAt('00:15')->withoutOverlapping();
Schedule::command('salary-scale:process')->dailyAt('00:20')->withoutOverlapping();
