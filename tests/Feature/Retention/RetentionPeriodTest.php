<?php

declare(strict_types=1);

use App\Models\Principal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Tests\Support\Api;
use Tests\Support\ObservationScene;

const INCIDENT = '/api/incidents/INC-0001';

/** @return array<string, mixed> */
function closeIncident(ObservationScene $s, array $extra = []): array
{
    $version = $s->lead->get(INCIDENT)->json('version');

    return $s->lead->post(INCIDENT.'/status', ['status' => 'closed', 'version' => $version, ...$extra])->assertOk()->json();
}

function admin(): Api
{
    return Api::as(Principal::factory()->admin()->create(['username' => 'root']));
}

it('sets the Retention Period from the system default when a Lead closes, or from the Lead\'s choice', function (): void {
    Date::setTestNow('2026-12-04T10:00:00Z');
    $s = ObservationScene::make();

    $closed = closeIncident($s);
    expect($closed['retention'])->toMatchArray(['years' => 2, 'set_by' => 'lead'])
        ->and(CarbonImmutable::parse((string) $closed['retention']['expires_at'])->toDateString())->toBe('2028-12-04');

    $reopened = $s->lead->post(INCIDENT.'/status', ['status' => 'open', 'version' => $closed['version']])->assertOk()->json();
    expect($reopened['retention'])->toBeNull();

    $again = closeIncident($s, ['retention_years' => 5]);
    expect($again['retention']['years'])->toBe(5)
        ->and(CarbonImmutable::parse((string) $again['retention']['expires_at'])->toDateString())->toBe('2031-12-04');
});

it('uses the Admin default for Incidents closed afterwards', function (): void {
    $s = ObservationScene::make();
    admin()->put('/api/admin/retention/default', ['years' => 3])->assertOk()->assertJsonPath('default_years', 3);

    expect(closeIncident($s)['retention']['years'])->toBe(3);
});

it('refuses a Retention Period that is not offered, or one sent when not closing', function (): void {
    $s = ObservationScene::make();
    $version = $s->lead->get(INCIDENT)->json('version');

    $s->lead->post(INCIDENT.'/status', ['status' => 'closed', 'version' => $version, 'retention_years' => 4])->assertUnprocessable();
    $s->lead->post(INCIDENT.'/status', ['status' => 'contained', 'version' => $version, 'retention_years' => 3])->assertUnprocessable()->assertJsonValidationErrors('retention_years');
    $s->lead->get(INCIDENT)->assertJsonPath('status', 'open');
    admin()->put('/api/admin/retention/default', ['years' => 4])->assertUnprocessable();
});

it('lets only an Admin read or change retention settings', function (): void {
    $s = ObservationScene::make();

    $s->lead->get('/api/admin/retention')->assertForbidden();
    $s->lead->put('/api/admin/retention/default', ['years' => 3])->assertForbidden();
    admin()->get('/api/admin/retention')->assertOk()->assertJsonPath('default_years', 2)->assertJsonPath('allowed_years', [1, 2, 3, 5]);
});

it('lists closed Incidents with their period and purge state for an Admin, metadata only', function (): void {
    $s = ObservationScene::make();
    closeIncident($s, ['retention_years' => 1]);

    $row = admin()->get('/api/admin/retention')->assertOk()->json('closed.0');
    expect($row)->toMatchArray(['code' => 'INC-0001', 'years' => 1, 'set_by' => 'lead', 'purge' => 'not_yet'])
        ->and(array_keys($row))->not->toContain('summary');
});
