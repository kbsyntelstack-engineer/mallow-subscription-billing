<?php

use Illuminate\Support\Facades\Schedule;

// Keeps the dashboard at most ten minutes behind the raw events.
Schedule::command('usage:aggregate')->everyTenMinutes()->withoutOverlapping()->onOneServer();

// Hourly rather than nightly: midnight falls at a different hour for each merchant's time zone.
Schedule::command('billing:run')->hourly()->withoutOverlapping()->onOneServer();
