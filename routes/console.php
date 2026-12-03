<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('ledger:verify')
    ->dailyAt('03:00')
    ->timezone('Africa/Algiers')
    ->withoutOverlapping();

Schedule::command('dues:generate')
    ->dailyAt('01:00')
    ->timezone('Africa/Algiers')
    ->withoutOverlapping();

Schedule::command('attendance:auto-close')
    ->everyMinute()
    ->timezone('Africa/Algiers')
    ->withoutOverlapping();

Schedule::command('timeline:overdue')
    ->dailyAt('01:15')
    ->timezone('Africa/Algiers')
    ->withoutOverlapping();

Schedule::command('clients:refresh-lifecycle')
    ->dailyAt('01:30')
    ->timezone('Africa/Algiers')
    ->withoutOverlapping();

Schedule::command('services:apply-scheduled-ends')
    ->dailyAt('01:45')
    ->timezone('Africa/Algiers')
    ->withoutOverlapping(60);

Schedule::command('deadlines:refresh')
    ->dailyAt('02:00')
    ->timezone('Africa/Algiers')
    ->withoutOverlapping(60);

// Secrets due to be changed (VLT-13), before the morning digest.
Schedule::command('vault:rotation-due')
    ->dailyAt('02:15')
    ->timezone('Africa/Algiers')
    ->withoutOverlapping(60);

// A run killed mid-check (deploy, restart) must not hold the lock for a day: 5 minutes.
Schedule::command('monitors:run')
    ->everyMinute()
    ->timezone('Africa/Algiers')
    ->withoutOverlapping(5);

Schedule::command('monitors:prune')
    ->weeklyOn(0, '03:00')
    ->timezone('Africa/Algiers')
    ->withoutOverlapping(60);

Schedule::command('notifications:digest')
    ->dailyAt('07:30')
    ->timezone('Africa/Algiers')
    ->withoutOverlapping(60);
