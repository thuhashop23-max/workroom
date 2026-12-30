<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('campaigns:process-scheduled')->everyMinute()->withoutOverlapping();
Schedule::command('calls:detect-stale')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('epbx:sync-balance')->everyThirtyMinutes()->withoutOverlapping();
Schedule::command('inbox:sync-facebook')->everyMinute()->withoutOverlapping();
Schedule::command('youtube:sync')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('ai-studio:generate-daily')->hourly()->withoutOverlapping();
