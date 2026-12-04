<?php

declare(strict_types=1);

use App\Incidents\Incident;
use App\Observations\Observation;
use Illuminate\Support\Facades\Artisan;

it('seeds only in the local environment', function (): void {
    expect(Artisan::call('dev:seed'))->toBe(1)->and(Incident::query()->count())->toBe(0);
});

it('seeds each Incident whole and converges when run again', function (): void {
    app()['env'] = 'local';
    expect(Artisan::call('dev:seed'))->toBe(0);
    $counts = [Incident::query()->count(), Observation::query()->count()];
    expect(Artisan::call('dev:seed'))->toBe(0)
        ->and([Incident::query()->count(), Observation::query()->count()])->toBe($counts)
        ->and($counts[0])->toBe(2);
});
