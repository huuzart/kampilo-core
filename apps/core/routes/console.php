<?php

use App\Console\Commands\CheckAuthentication;
use App\Console\Commands\PruneAuthenticationEvents;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command(CheckAuthentication::class)->everyMinute();
if (config('access_audit.enabled') === true && config('access_audit.prune_approved') === true) {
    Schedule::command('security:prune-audit')->dailyAt('02:47')->timezone('UTC');
}
Schedule::command(PruneAuthenticationEvents::class)->hourlyAt(17)->timezone('UTC');
