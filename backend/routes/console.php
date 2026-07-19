<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// ─── SocialLink Scheduled Tasks ───────────────────────────────────────────────

// Every minute: dispatch pending scheduled posts whose time has arrived to n8n.
Schedule::command('posts:dispatch-due')->everyMinute()->withoutOverlapping();
