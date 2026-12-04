<?php

declare(strict_types=1);

use App\Models\Principal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Tests\Support\Api;
use Tests\Support\Json;
use Tests\Support\ObservationScene;
use Tests\Support\Parsed;

const INCIDENT = '/api/incidents/INC-0001';

/**
 * @param  array<string, mixed>  $extra
 * @return array<string, mixed>
 */
function closeIncident(ObservationScene $s, array $extra = []): array
{
    $version = $s->lead->get(INCIDENT)->json('version');

    return Parsed::decode((string) $s->lead->post(INCIDENT.'/status', ['status' => 'closed', 'version' => $version, ...$extra])->assertOk()->getContent());
}

function admin(): Api
{
    return Api::as(Principal::factory()->admin()->create(['username' => 'root']));
}

it('sets the Retention Period from the system default when a Lead closes, or from the Lead\'s choice', function (): void {
    Date::setTestNow('2026-12-04T10:00:00Z');
    $s = ObservationScene::make();

    $closed = Parsed::map(closeIncident($s), 'retention');
    expect($closed)->toMatchArray(['years' => 2, 'set_by' => 'lead'])
        ->and(CarbonImmutable::parse(Parsed::str($closed, 'expires_at'))->toDateString())->toBe('2028-12-04');

    $s->lead->post(INCIDENT.'/status', ['status' => 'open', 'version' => $s->lead->get(INCIDENT)->json('version')])->assertOk()->assertJsonPath('retention', null);

    $again = Parsed::map(closeIncident($s, ['retention_years' => 5]), 'retention');
    expect(Parsed::int($again, 'years'))->toBe(5)
        ->and(CarbonImmutable::parse(Parsed::str($again, 'expires_at'))->toDateString())->toBe('2031-12-04');
});

it('uses the Admin default for Incidents closed afterwards', function (): void {
    $s = ObservationScene::make();
    admin()->put('/api/admin/retention/default', ['years' => 3])->assertOk()->assertJsonPath('default_years', 3);

    expect(Parsed::int(Parsed::map(closeIncident($s), 'retention'), 'years'))->toBe(3);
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

    $row = Json::row(admin()->get('/api/admin/retention')->assertOk(), 'closed.0');
    expect($row)->toMatchArray(['code' => 'INC-0001', 'years' => 1, 'set_by' => 'lead', 'purge' => 'not_yet'])
        ->and(array_keys($row))->not->toContain('summary');
});

it('lets an Admin change one closed Incident\'s period against its version, keeping the Lead as setter', function (): void {
    Date::setTestNow('2026-12-04T10:00:00Z');
    $s = ObservationScene::make();
    $period = Parsed::map(closeIncident($s), 'retention');
    $version = Parsed::int($period, 'version');
    $admin = admin();

    $admin->put('/api/admin/retention/incidents/INC-0001', ['years' => 4, 'version' => $version])->assertUnprocessable();
    $admin->put('/api/admin/retention/incidents/INC-0001', ['years' => 5, 'version' => $version + 7])->assertConflict()->assertJsonPath('current.years', 2);
    $row = Json::row($admin->put('/api/admin/retention/incidents/INC-0001', ['years' => 5, 'version' => $version])->assertOk(), 'closed.0');

    expect($row)->toMatchArray(['years' => 5, 'set_by' => 'lead', 'version' => $version + 1])
        ->and(CarbonImmutable::parse(Parsed::str($row, 'expires_at'))->toDateString())->toBe('2031-12-04');
    $s->lead->get(INCIDENT)->assertJsonPath('retention.years', 5);
    $audit = DB::table('audit_log')->where('entity_type', 'retention_periods')->where('action', 'updated')->first();
    expect($audit?->author_id)->toBe(Principal::query()->where('username', 'root')->firstOrFail()->id);
});

it('keeps a Lead or an open Incident from changing a period through the Admin route', function (): void {
    $s = ObservationScene::make();
    $s->lead->put('/api/admin/retention/incidents/INC-0001', ['years' => 5, 'version' => 1])->assertForbidden();
    admin()->put('/api/admin/retention/incidents/INC-0001', ['years' => 5, 'version' => 1])->assertNotFound();
});
