<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;

it('documents /healthz with the HealthReport schema', function () {
    $path = tempnam(sys_get_temp_dir(), 'openapi');
    assert(is_string($path));

    try {
        Artisan::call('scramble:export', ['--path' => $path]);
        $document = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    } finally {
        unlink($path);
    }

    expect(array_keys((array) data_get($document, 'paths./healthz.get.responses')))->toBe([200, 503])
        ->and(data_get($document, 'components.schemas.HealthReport.required'))->toBe(['status', 'checks'])
        ->and(data_get($document, 'components.schemas.CheckStatus.enum'))->toBe(['ok', 'failing']);
});
