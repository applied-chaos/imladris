<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

Schedule::command('agent-runs:close-idle')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('evidence:requeue-stalled')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('evidence:expire-uploads')->hourly()->withoutOverlapping();
Schedule::command('purges:resume')->hourly()->withoutOverlapping();
