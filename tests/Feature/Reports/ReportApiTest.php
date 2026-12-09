<?php

declare(strict_types=1);

use App\Incidents\IncidentOwnership;
use App\Incidents\Role;
use App\Models\Principal;
use App\Reports\PublishedReport;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\Api;
use Tests\Support\Asserted;
use Tests\Support\Incidents;
use Tests\Support\Json;
use Tests\Support\Observed;
use Tests\Support\Reported;
use Tests\Support\Reviewed;
use Tests\Support\Vulnerable;

it('reports accepted Assertions with confidence, Independent Support and the Observations and Evidence behind them', function (): void {
    Reviewed::at('09:00:00');
    $incident = Incidents::create('Web breach');
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    [$reviewer] = Reviewed::reviewer($incident);
    $item = Observed::evidence($incident, by: $investigator);
    $observation = Json::string($api->post(Observed::path($incident), Observed::body($item))->assertCreated(), 'observation.reference');
    [$reference, $revision] = Reviewed::propose($incident, $api, [['relation' => 'supports', 'observation' => $observation]], [
        'statement' => 'A payload ran on the host.',
        'assessment' => ['confidence' => 'medium', 'rationale' => 'One log line.', 'method' => 'analyst'],
    ]);
    Reviewed::at('09:30:00');
    Reviewed::review($reviewer, $incident, $reference, $revision)->assertCreated();

    $report = $api->get(Reported::path($incident))->assertOk();

    expect($report->json('report.incident'))->toBe(['reference' => $incident->reference, 'title' => 'Web breach'])
        ->and($report->json('report.counts.accepted'))->toBe(1)
        ->and($report->json('report.limitations'))->toBe([])
        ->and(data_get($report->json('report.conclusions'), '0'))->toMatchArray([
            'reference' => $reference,
            'type' => 'execution',
            'statement' => 'A payload ran on the host.',
            'revision' => 1,
            'confidence' => 'medium',
            'review_status' => 'reviewed',
            'observations' => [$observation],
            'evidence' => [$item->reference],
            'restricted_evidence' => 0,
            'independent_support' => ['evidence_objects' => 1, 'supporting_observations' => 1, 'single_source' => false],
        ])
        ->and($report->json('markdown'))->toContain('## Conclusions', "### {$reference} (execution)", 'A payload ran on the host.', $observation, $item->reference);
});

it('lists unreviewed, disputed and stale Assertions as limitations, and keeps a revised Assertion nobody re-reviewed out of the conclusions', function (): void {
    Reviewed::at('09:00:00');
    $incident = Incidents::create();
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    [$reviewer] = Reviewed::reviewer($incident);
    [$unreviewed] = Reviewed::propose($incident, $api, [], ['statement' => 'Nobody looked at this.']);
    [$disputed, $disputedRevision] = Reviewed::propose($incident, $api, [], ['statement' => 'Contested claim.']);
    [$stale, $staleRevision] = Reviewed::propose($incident, $api, [], ['statement' => 'Claim that moved on.']);
    Reviewed::review($reviewer, $incident, $disputed, $disputedRevision, 'dispute', 'Logs say otherwise.')->assertCreated();
    Reviewed::review($reviewer, $incident, $stale, $staleRevision)->assertCreated();
    Reviewed::at('10:00:00');
    $api->patch(Asserted::path($incident, "/{$stale}"), Reported::revision($staleRevision, 'Claim that moved on, reworded.'))->assertOk();

    $report = $api->get(Reported::path($incident))->assertOk();
    $limits = array_map(static fn (string $kind, string $assertion): string => "{$kind}:{$assertion}", Json::column($report, 'kind', 'report.limitations'), Json::column($report, 'assertion', 'report.limitations'));

    expect($limits)->toBe(["unreviewed:{$unreviewed}", "disputed:{$disputed}", "stale:{$stale}"])
        ->and(Json::column($report, 'reference', 'report.conclusions'))->toBe([])
        ->and($report->json('report.counts'))->toMatchArray(['accepted' => 1, 'proposed' => 1, 'disputed' => 1, 'stale' => 1])
        ->and($report->json('report.limitations.1.detail'))->toContain('Logs say otherwise.')
        ->and($report->json('markdown'))->toContain('## Limitations', 'Contested claim.');
});

it('flags a high-confidence conclusion that rests on one source', function (): void {
    Reviewed::at('09:00:00');
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    [$reviewer] = Reviewed::reviewer($incident);
    [$reference, $revision] = Reviewed::propose($incident, $api, [Asserted::supports(Asserted::observation($incident, $investigator))], [
        'assessment' => ['confidence' => 'high', 'rationale' => 'Sure.', 'method' => 'analyst'],
    ]);
    Reviewed::review($reviewer, $incident, $reference, $revision)->assertCreated();

    $kinds = Json::column($api->get(Reported::path($incident))->assertOk(), 'kind', 'report.limitations');

    expect($kinds)->toBe(['single_source']);
});

it('is as of the time asked: Reviews and Revisions after it are not in it', function (): void {
    Reviewed::at('09:00:00');
    $incident = Incidents::create();
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    [$reviewer] = Reviewed::reviewer($incident);
    [$reference, $revision] = Reviewed::propose($incident, $api, [], ['statement' => 'First wording.']);
    Reviewed::at('10:00:00');
    Reviewed::review($reviewer, $incident, $reference, $revision)->assertCreated();
    Reviewed::at('11:00:00');

    $before = $api->get(Reported::path($incident, '2026-12-10T09:30:00Z'))->assertOk();
    $after = $api->get(Reported::path($incident, '2026-12-10T10:30:00Z'))->assertOk();

    expect($before->json('report.as_of'))->toBe('2026-12-10T09:30:00.000000Z')
        ->and($before->json('report.conclusions'))->toBe([])
        ->and(Json::column($before, 'kind', 'report.limitations'))->toBe(['unreviewed'])
        ->and(Json::column($after, 'reference', 'report.conclusions'))->toBe([$reference])
        ->and($api->get(Reported::path($incident, '2026-12-10T08:00:00Z'))->json('report.counts.proposed'))->toBe(0);
});

it('refuses an as_of in the future or that is not a time', function (): void {
    Reviewed::at('09:00:00');
    $incident = Incidents::create();
    $reviewer = Reported::reviewer($incident);

    $reviewer->get(Reported::path($incident, '2026-12-10T09:00:01Z'))->assertUnprocessable();
    $reviewer->get(Reported::path($incident, 'yesterday-ish'))->assertUnprocessable();
    $reviewer->post(Reported::publishPath($incident), ['as_of' => '2026-12-11T00:00:00Z'])->assertUnprocessable();
    expect(PublishedReport::query()->count())->toBe(0);
});

it('gives the same bytes and digest for the same as-of time', function (): void {
    Reviewed::at('09:00:00');
    $incident = Incidents::create();
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    Reviewed::propose($incident, $api, [], ['statement' => 'One.']);
    Reviewed::propose($incident, $api, [], ['statement' => 'Two.']);
    Reviewed::at('09:10:00');

    $first = $api->get(Reported::path($incident, '2026-12-10T09:05:00Z'))->assertOk();
    $second = $api->get(Reported::path($incident, '2026-12-10T09:05:00Z'))->assertOk();

    expect($second->json())->toBe($first->json())
        ->and($first->json('digest'))->toMatch('/^[0-9a-f]{64}$/')
        ->and($first->json('markdown_digest'))->toBe(hash('sha256', Json::string($first, 'markdown')));
});

it('publishes an immutable Published Report with digest, as-of time and author, and a Reviewer only', function (): void {
    Reviewed::at('09:00:00');
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $reviewer = Incidents::holding(Role::Reviewer, $incident);
    [$reference, $revision] = Reviewed::propose($incident, $api, [], ['statement' => 'Looked at.']);
    Reviewed::review(Api::as($reviewer), $incident, $reference, $revision)->assertCreated();
    Reviewed::at('09:30:00');

    $api->post(Reported::publishPath($incident), [])->assertForbidden();
    Api::as(Incidents::holding(Role::ReadOnlyStakeholder, $incident))->post(Reported::publishPath($incident), [])->assertForbidden();
    Api::as(Incidents::holding(Role::Agent, $incident))->post(Reported::publishPath($incident), [])->assertForbidden();

    $published = Api::as($reviewer)->post(Reported::publishPath($incident), ['as_of' => '2026-12-10T09:15:00Z'])->assertCreated();
    $preview = $api->get(Reported::path($incident, '2026-12-10T09:15:00Z'))->assertOk();

    expect($published->json('reference'))->toMatch('/^RPT-\d+$/')
        ->and($published->json('as_of'))->toBe('2026-12-10T09:15:00.000000Z')
        ->and($published->json('published_by'))->toBe($reviewer->username)
        ->and($published->json('digest'))->toBe($preview->json('digest'))
        ->and($published->json('markdown'))->toBe($preview->json('markdown'))
        ->and($published->json('report'))->toBe($preview->json('report'))
        ->and(DB::table('audit_log')->where('entity_type', 'published_reports')->where('action', 'created')->count())->toBe(1);

    $stored = PublishedReport::query()->firstOrFail();
    expect(fn () => DB::table('published_reports')->update(['markdown' => 'changed']))->toThrow(QueryException::class)
        ->and(fn () => DB::table('published_reports')->delete())->toThrow(QueryException::class)
        ->and(fn () => $stored->update(['markdown' => 'changed']))->toThrow(LogicException::class)
        ->and(fn () => $stored->delete())->toThrow(LogicException::class)
        ->and(hash('sha256', $stored->content))->toBe($stored->digest);
});

it('does not change a Published Report when the Incident moves on, and publishing the same report again writes nothing', function (): void {
    Reviewed::at('09:00:00');
    $incident = Incidents::create();
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    $reviewer = Api::as(Incidents::holding(Role::Reviewer, $incident));
    Reviewed::propose($incident, $api, [], ['statement' => 'Early claim.']);
    Reviewed::at('09:30:00');

    $first = $reviewer->post(Reported::publishPath($incident), ['as_of' => '2026-12-10T09:10:00Z'])->assertCreated();
    Reviewed::propose($incident, $api, [], ['statement' => 'Later claim.']);
    Reviewed::at('10:00:00');
    $again = $reviewer->post(Reported::publishPath($incident), ['as_of' => '2026-12-10T09:10:00Z'])->assertOk();
    $later = $reviewer->post(Reported::publishPath($incident), [])->assertCreated();

    expect($again->json())->toBe($first->json())
        ->and(PublishedReport::query()->count())->toBe(2)
        ->and(DB::table('audit_log')->where('entity_type', 'published_reports')->count())->toBe(2)
        ->and($later->json('reference'))->not->toBe($first->json('reference'))
        ->and($later->json('report.counts.proposed'))->toBe(2);

    $fetched = $api->get(Reported::publishPath($incident, '/'.Json::string($first, 'reference')))->assertOk();
    $list = $api->get(Reported::publishPath($incident))->assertOk();

    expect($fetched->json())->toBe($first->json())
        ->and($fetched->json('report.counts.proposed'))->toBe(1)
        ->and(Json::column($list, 'reference', 'data'))->toBe([$later->json('reference'), $first->json('reference')])
        ->and($list->json('data.1'))->toMatchArray(['digest' => $first->json('digest'), 'limitations' => 1, 'conclusions' => 0]);
});

it('keeps a Published Report to its own Incident and gives nobody else a read', function (): void {
    Reviewed::at('09:00:00');
    $incident = Incidents::create();
    $other = Incidents::create();
    $published = Api::as(Incidents::holding(Role::Reviewer, $incident))->post(Reported::publishPath($incident), [])->assertCreated();
    $outsider = Api::as(Incidents::holding(Role::Reviewer, $other));

    $outsider->get(Reported::publishPath($incident, '/'.Json::string($published, 'reference')))->assertForbidden();
    $outsider->get(Reported::publishPath($other, '/'.Json::string($published, 'reference')))->assertNotFound();
    $outsider->get(Reported::path($incident))->assertForbidden();
});

it('escapes Markdown in free text so a statement cannot add structure to the report', function (): void {
    Reviewed::at('09:00:00');
    $incident = Incidents::create();
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    [$reviewer] = Reviewed::reviewer($incident);
    [$reference, $revision] = Reviewed::propose($incident, $api, [], ['statement' => "Done.\n\n## Fake heading\n[click](http://evil.example) <script>"]);
    Reviewed::review($reviewer, $incident, $reference, $revision)->assertCreated();

    $markdown = $api->get(Reported::path($incident))->assertOk()->json('markdown');

    expect($markdown)->not->toContain("\n## Fake heading")
        ->and($markdown)->not->toContain('[click](')
        ->and($markdown)->not->toContain('<script>')
        ->and($markdown)->toContain('Fake heading');
});

it('withholds Restricted Evidence from every reader of a report, including a Read-only stakeholder', function (): void {
    Reviewed::at('09:00:00');
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    [$reviewer] = Reviewed::reviewer($incident);
    $plain = Observed::evidence($incident, by: $investigator);
    $secret = Observed::evidence($incident, "crown jewels\n", $investigator, ['sensitivity' => 'restricted', 'original_path' => '/vault/crown-jewels.txt']);
    $shown = Json::string($api->post(Observed::path($incident), Observed::body($plain))->assertCreated(), 'observation.reference');
    $hidden = Json::string($api->post(Observed::path($incident), Observed::body($secret, [
        'event' => Observed::authentication('vault-admin'),
        'evidence' => [['item' => $secret->reference, 'reference' => 'lines:1-1']],
    ]))->assertCreated(), 'observation.reference');
    [$reference, $revision] = Reviewed::propose($incident, $api, [['relation' => 'supports', 'observation' => $shown], ['relation' => 'supports', 'observation' => $hidden]]);
    Reviewed::review($reviewer, $incident, $reference, $revision)->assertCreated();
    $publisher = Api::as(Incidents::holding(Role::Reviewer, $incident));
    $reference = Json::string($publisher->post(Reported::publishPath($incident), [])->assertCreated(), 'reference');

    $readers = [
        'investigator' => $api,
        'reviewer' => $publisher,
        'stakeholder' => Api::as(Incidents::holding(Role::ReadOnlyStakeholder, $incident)),
        'operator' => Api::as(Incidents::holding(Role::BlueTeamOperator, $incident)),
    ];
    foreach ($readers as $name => $reader) {
        $views = [
            $reader->get(Reported::path($incident))->assertOk(),
            $reader->get(Reported::publishPath($incident, "/{$reference}"))->assertOk(),
        ];
        foreach ($views as $view) {
            $text = $view->getContent();
            expect($text)->not->toContain($secret->reference, "{$name} must not see the Restricted Item's reference")
                ->and($text)->not->toContain('crown-jewels', "{$name} must not see its name")
                ->and($text)->not->toContain('vault-admin', "{$name} must not see the Observation's content")
                ->and($text)->not->toContain($secret->claimed_sha256);
            expect($view->json('report.conclusions.0.evidence'))->toBe([$plain->reference])
                ->and($view->json('report.conclusions.0.restricted_evidence'))->toBe(1);
        }
    }
});

it('registers the Published Reports table as Incident-owned and exports its audit history', function (): void {
    Reviewed::at('09:00:00');
    $incident = Incidents::create();
    Api::as(Incidents::holding(Role::Reviewer, $incident))->post(Reported::publishPath($incident), [])->assertCreated();

    $owned = array_map(static fn ($t): string => $t->table, IncidentOwnership::tables());
    $admin = Api::as(Principal::factory()->admin()->create());
    $export = $admin->get("/api/v1/incidents/{$incident->reference}/audit-export")->assertOk();

    expect($owned)->toContain('published_reports')
        ->and(Json::column($export, 'entity_type', 'data'))->toContain('published_reports');
});

it('reports Vulnerability Instances as their accepted, reviewed State Assertions leave them, for a Read-only stakeholder too', function (): void {
    Reviewed::at('09:00:00');
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $host = Asserted::host($investigator);
    $instance = Vulnerable::instance($incident, $api, Vulnerable::register($api), $host);
    $exposure = Vulnerable::accepted($incident, $api, $instance, 'exposure', 'exposed');
    Reviewed::at('09:10:00');
    $remediation = Vulnerable::accepted($incident, $api, $instance, 'remediation', 'in_progress');
    Reviewed::at('09:20:00');
    $newer = Vulnerable::accepted($incident, $api, $instance, 'remediation', 'remediated');
    [$pending] = Vulnerable::propose($incident, $api, $instance, 'exploitation', 'suspected');
    Reviewed::at('09:30:00');

    $report = Api::as(Incidents::holding(Role::ReadOnlyStakeholder, $incident))->get(Reported::path($incident))->assertOk();

    expect($report->json('report.vulnerabilities'))->toHaveCount(1)
        ->and($report->json('report.vulnerabilities.0.instance'))->toBe($instance)
        ->and($report->json('report.vulnerabilities.0.name'))->toBe("CVE-2024-3094 on {$host->current?->typed()->name}")
        ->and($report->json('report.vulnerabilities.0.readings'))->toBe([
            ['dimension' => 'exposure', 'value' => 'exposed', 'assertion' => $exposure],
            ['dimension' => 'remediation', 'value' => 'remediated', 'assertion' => $newer],
        ])
        ->and(Json::column($report, 'assertion', 'report.limitations'))->toBe([$pending])
        ->and($report->json('markdown'))->toContain('## Vulnerabilities', "{$instance} CVE-2024-3094", "remediation remediated ({$newer})")
        ->and($report->json('markdown'))->not->toContain("remediation in_progress ({$remediation})");

    $before = $api->get(Reported::path($incident, '2026-12-10T09:15:00Z'))->assertOk();
    expect($before->json('report.vulnerabilities.0.readings.1'))->toBe(['dimension' => 'remediation', 'value' => 'in_progress', 'assertion' => $remediation]);
});

it('re-renders the same as_of to the same report after a Clock-skew Correction is revised or removed', function (string $later): void {
    Reviewed::at('09:00:00');
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    [$reviewer] = Reviewed::reviewer($incident);
    $item = Observed::evidence($incident, by: $investigator);
    $observation = Json::string($api->post(Observed::path($incident), Observed::body($item))->assertCreated(), 'observation.reference');
    [$reference, $revision] = Reviewed::propose($incident, $api, [['relation' => 'supports', 'observation' => $observation]]);
    Reviewed::at('10:00:00');
    Reviewed::review($reviewer, $incident, $reference, $revision)->assertCreated();
    Reviewed::at('11:00:00');
    $base = "/api/v1/incidents/{$incident->reference}/clock-skew-corrections";
    $correction = $api->post($base, ['source' => $item->reference, 'offset_seconds' => -240, 'valid_from' => '2026-10-01T00:00:00Z', 'valid_until' => '2026-11-01T00:00:00Z', 'rationale' => 'ran 4 minutes fast'])->assertCreated();
    Reviewed::at('12:00:00');
    $first = $api->get(Reported::path($incident, '2026-12-10T11:30:00Z'))->assertOk();

    Reviewed::at('13:00:00');
    $path = $base.'/'.Json::string($correction, 'id');
    $later === 'revised'
        ? $api->patch($path, ['offset_seconds' => -300, 'version' => 1])->assertOk()
        : $api->delete("{$path}?version=1")->assertNoContent();
    Reviewed::at('14:00:00');
    $again = $api->get(Reported::path($incident, '2026-12-10T11:30:00Z'))->assertOk();

    expect(Json::column($first, 'kind', 'report.limitations'))->toContain('stale')
        ->and($again->json('report'))->toBe($first->json('report'));
})->with(['revised', 'removed']);
