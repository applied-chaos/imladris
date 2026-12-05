<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

if (config('nvd.schedule') === 'daily') {
    Schedule::command('nvd:mirror --only=modified')->daily()->withoutOverlapping();
    Schedule::command('nvd:mirror --only=yearly')->weekly()->withoutOverlapping();
}
