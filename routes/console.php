<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

Schedule::command('agent-runs:close-idle')->everyFifteenMinutes()->withoutOverlapping();
