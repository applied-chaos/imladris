<?php

declare(strict_types=1);

use App\Actions\CourseOfAction;
use App\Data\ReportContentData;
use App\Evidence\Evidence;
use App\Evidence\NamedMember;
use App\Findings\Finding;
use App\Incidents\Incident;
use App\Indicators\Indicator;
use App\Jobs\GenerateReportExport;
use App\Models\Principal;
use App\Observations\Observation;
use App\Observations\Relationship;
use App\Reports\Export\MarkdownRenderer;
use App\Reports\Export\PdfRenderer;
use App\Reports\IncidentReport;
use App\Timeline\Event;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\ActionScene;
use Tests\Support\Api;
use Tests\Support\IndicatorScene;
use Tests\Support\Json;
use Tests\Support\ObservationScene;
use Tests\Support\Parsed;
use Tests\Support\TimelineScene;

const REPORTS = TimelineScene::BASE.'/reports';

/** Evidence EV-001/EV-002, Findings and Events in every state the Report has to sort. */
function reportScene(): ObservationScene
{
    Storage::fake();
    Queue::fake();
    $s = ObservationScene::make();
    ObservationScene::evidence();
    ObservationScene::evidence('EV-002');
    $s->record('host', ['name' => 'fs-01']);
    $s->record('host', ['name' => 'dc-01']);
    ObservationScene::relate('HO-001', 'HO-002', 'related-to');
    $s->analyst->post(TimelineScene::BASE.'/relationships/RL-001/citations', ['evidence' => 'EV-002', 'locator' => 'row 9', 'excerpt' => 'both seen'])->assertCreated();

    $finding = static fn (string $statement, array $citations = [], ?Api $as = null) => ($as ?? $s->analyst)
        ->post(TimelineScene::BASE.'/findings', ['statement' => $statement, 'narrative' => "About {$statement}", 'citations' => $citations])->assertCreated();
    $finding('Backup account used', [['target' => 'EV-001', 'locator' => 'line 4', 'excerpt' => 'logon ok']]);
    $finding('Nothing cited');
    $finding('Agent claim', [['target' => 'EV-001']], $s->agent);
    $finding('Hosts talk', [['target' => 'RL-001']]);

    TimelineScene::event($s, ['description' => 'Logon', 'time' => '2026-11-28T02:25:48Z', 'observations' => ['HO-001'], 'citations' => [['evidence' => 'EV-001', 'locator' => 'line 4']]]);
    TimelineScene::event($s, ['description' => 'Uncited event', 'time' => '2026-11-28T03:00:00Z']);

    return $s;
}

/**
 * @param  TestResponse<Response>  $report
 * @return array<int, array<string, mixed>> footnotes by number
 */
function notesByNumber(TestResponse $report): array
{
    $notes = [];
    foreach (Json::rows($report, 'content.footnotes') as $note) {
        $notes[Parsed::int($note, 'n')] = $note;
    }

    return $notes;
}

function generateReport(ObservationScene $s): void
{
    $s->analyst->post(REPORTS)->assertCreated();
}

it('builds a Report of accepted, Supported Findings and Events, footnoting every statement to Evidence hashes', function (): void {
    $s = reportScene();
    $report = $s->analyst->post(REPORTS)->assertCreated();

    $report->assertJsonPath('code', 'RP-001')->assertJsonPath('status', 'draft')->assertJsonPath('generated_by', 'analyst')
        ->assertJsonPath('content.banner', 'AMBER')->assertJsonPath('content.incident_code', 'INC-0001');
    $findings = Json::rows($report, 'content.findings');
    expect(array_column($findings, 'code'))->toBe(['FD-001', 'FD-004'])
        ->and(array_column($findings, 'text'))->toBe(['Backup account used', 'Hosts talk'])
        ->and($findings[0]['detail'])->toBe('About Backup account used');

    $notes = notesByNumber($report);
    $first = $notes[Parsed::ints($findings[0], 'footnotes')[0]];
    expect($first)->toMatchArray(['kind' => 'evidence', 'reference' => 'EV-001', 'sha256' => hash('sha256', 'EV-001'), 'stance' => 'supports', 'locator' => 'line 4', 'excerpt' => 'logon ok']);
    $chain = array_map(static fn (int $n): string => Parsed::str($notes[$n], 'reference'), Parsed::ints($findings[1], 'footnotes'));
    expect($chain)->toBe(['RL-001', 'EV-002']);

    $timeline = Json::rows($report, 'content.timeline');
    expect(array_column($timeline, 'code'))->toBe(['EVT-001'])
        ->and($timeline[0]['time'])->toBe('2026-11-28T02:25:48Z')->and(Parsed::ints($timeline[0], 'footnotes'))->not->toBeEmpty();
    foreach ([...$findings, ...$timeline] as $statement) {
        expect(Parsed::ints($statement, 'footnotes'))->not->toBeEmpty();
    }
    $report->assertJsonPath('content.omitted.findings_not_supported', 1)->assertJsonPath('content.omitted.findings_unreviewed', 1)
        ->assertJsonPath('content.omitted.events_not_supported', 1);
});

it('footnotes a status Event to the audit log and keeps it in the Timeline', function (): void {
    $s = reportScene();
    $s->lead->post(TimelineScene::BASE.'/status', ['status' => 'contained', 'version' => 1, 'reason' => 'Isolated'])->assertOk();

    $report = $s->analyst->post(REPORTS)->assertCreated();
    $timeline = Json::rows($report, 'content.timeline');
    $notes = notesByNumber($report);
    $status = array_values(array_filter($timeline, static fn (array $e): bool => str_contains(Parsed::str($e, 'text'), 'contained')))[0];
    $note = $notes[Parsed::ints($status, 'footnotes')[0]];

    expect($note['kind'])->toBe('audit')->and($note['title'])->toContain('lead')->and($note['reference'])->toBe($status['code']);
});

it('takes its banner from the highest TLP included, so a ceiling above the default lets stricter records in', function (): void {
    $s = reportScene();
    Finding::query()->where('code', 'FD-001')->update(['tlp' => 'RED']);

    $s->analyst->post(REPORTS, ['ceiling' => 'RED'])->assertCreated()->assertJsonPath('content.banner', 'RED')->assertJsonPath('content.ceiling', 'RED')
        ->assertJsonPath('content.omitted.above_ceiling', 0)->assertJsonPath('content.findings.0.code', 'FD-001');
});

it('leaves out records above the Export Ceiling (the Incident default unless given) and says how many', function (): void {
    $s = reportScene();
    Finding::query()->where('code', 'FD-001')->update(['tlp' => 'RED']);
    Event::query()->where('code', 'EVT-001')->update(['tlp' => 'AMBER+STRICT']);

    $report = $s->analyst->post(REPORTS)->assertCreated()->assertJsonPath('content.banner', 'AMBER')->assertJsonPath('content.ceiling', 'AMBER');

    expect(array_column(Json::rows($report, 'content.findings'), 'code'))->toBe(['FD-004'])->and(Json::rows($report, 'content.timeline'))->toBe([]);
    $report->assertJsonPath('content.omitted.above_ceiling', 2);
    $s->analyst->post(REPORTS, ['ceiling' => 'GREEN'])->assertCreated()->assertJsonPath('content.banner', 'GREEN')->assertJsonPath('content.omitted.above_ceiling', 3);
    $s->analyst->post(REPORTS, ['ceiling' => 'PURPLE'])->assertUnprocessable();
});

it('never footnotes Restricted Evidence or Evidence above the ceiling, and counts what it withheld', function (): void {
    $s = reportScene();
    $evidence = Evidence::query()->where('code', 'EV-001')->firstOrFail();
    NamedMember::query()->create(['incident_id' => $evidence->incident_id, 'evidence_id' => $evidence->id, 'principal_id' => Principal::query()->where('username', 'lead')->firstOrFail()->id, 'author_id' => $evidence->author_id]);
    Evidence::query()->where('code', 'EV-002')->update(['tlp' => 'RED']);

    $report = $s->analyst->post(REPORTS)->assertCreated();

    $references = Json::column($report, 'reference', 'content.footnotes');
    expect(array_intersect($references, ['EV-001', 'EV-002']))->toBe([])->and(in_array('RL-001', $references, true))->toBeTrue()
        ->and(Json::column($report, 'code', 'content.findings'))->toBe(['FD-001', 'FD-004']);
    $report->assertJsonPath('content.omitted.citations_withheld', 2);
    expect(str_contains((string) $report->getContent(), hash('sha256', 'EV-001')))->toBeFalse();
});

it('leaves a Claim above the ceiling out of the footnotes, with whatever it rests on', function (): void {
    $s = reportScene();
    Relationship::query()->where('code', 'RL-001')->update(['tlp' => 'RED']);

    $report = $s->analyst->post(REPORTS)->assertCreated();

    expect(array_intersect(Json::column($report, 'reference', 'content.footnotes'), ['RL-001', 'EV-002']))->toBe([]);
    $report->assertJsonPath('content.omitted.citations_withheld', 1);
});

it('does not name Hosts above the ceiling in an Event', function (): void {
    $s = reportScene();
    Observation::query()->where('code', 'HO-001')->update(['tlp' => 'RED']);

    $report = $s->analyst->post(REPORTS)->assertCreated();

    expect(Json::rows($report, 'content.timeline')[0]['context'])->toBe('')->and(array_filter(Json::rows($report, 'content.footnotes'), static fn (array $n): bool => str_contains(Parsed::str($n, 'title'), 'fs-01')))->toBe([]);
});

it('prints the ceiling and the counts in the exported file', function (): void {
    $s = reportScene();
    Finding::query()->where('code', 'FD-001')->update(['tlp' => 'RED']);
    $s->analyst->post(REPORTS)->assertCreated();
    $s->lead->post(REPORTS.'/RP-001/approve', ['version' => 1])->assertOk();
    $id = Json::string($s->lead->post(REPORTS.'/RP-001/exports', ['format' => 'markdown'])->assertStatus(202), 'id');
    app()->call([new GenerateReportExport($id), 'handle']);

    expect((string) $s->lead->get(REPORTS."/RP-001/exports/{$id}/download")->getContent())->toContain('Export Ceiling TLP:AMBER')->toContain('statements 1');
    $listed = Api::rows($s->lead->get(REPORTS.'/RP-001/exports')->assertOk());
    expect($listed[0])->toMatchArray(['ceiling' => 'AMBER', 'omitted_above_ceiling' => 1, 'citations_withheld' => 0]);
});

it('lets people who write generate a Report and everyone in the Incident read it', function (): void {
    $s = reportScene();
    $s->viewer->post(REPORTS)->assertForbidden();
    $s->agent->post(REPORTS)->assertForbidden();
    $s->outsider->post(REPORTS)->assertNotFound();
    generateReport($s);
    $s->lead->post(REPORTS)->assertCreated()->assertJsonPath('code', 'RP-002');

    $list = Api::rows($s->viewer->get(REPORTS)->assertOk());
    expect(array_column($list, 'code'))->toBe(['RP-002', 'RP-001'])->and($list[0])->not->toHaveKey('content');
    $s->viewer->get(REPORTS.'/RP-001')->assertOk()->assertJsonPath('content.findings.0.code', 'FD-001');
    $s->outsider->get(REPORTS.'/RP-001')->assertNotFound();
    $s->viewer->get(REPORTS.'/RP-009')->assertNotFound();
});

it('freezes the Report as generated and needs a Lead to approve it, once', function (): void {
    $s = reportScene();
    generateReport($s);
    $s->analyst->post(TimelineScene::BASE.'/findings', ['statement' => 'Later', 'citations' => [['target' => 'EV-001']]])->assertCreated();

    $s->analyst->post(REPORTS.'/RP-001/approve', ['version' => 1])->assertForbidden();
    $s->agent->post(REPORTS.'/RP-001/approve', ['version' => 1])->assertForbidden();
    $s->lead->post(REPORTS.'/RP-001/approve', ['version' => 9])->assertConflict()->assertJsonPath('current.status', 'draft');
    $s->lead->post(REPORTS.'/RP-001/approve', ['version' => 1])->assertOk()->assertJsonPath('status', 'approved')->assertJsonPath('approved_by', 'lead')->assertJsonPath('version', 2);
    $s->lead->post(REPORTS.'/RP-001/approve', ['version' => 1])->assertOk()->assertJsonPath('version', 2);

    expect(Json::column($s->viewer->get(REPORTS.'/RP-001'), 'code', 'content.findings'))->toBe(['FD-001', 'FD-004']);
    expect(DB::table('audit_log')->where('entity_type', 'incident_reports')->where('action', 'updated')->count())->toBe(1);
});

it('exports only an approved Report, as Markdown or PDF, asynchronously with an audited SHA-256', function (): void {
    $s = reportScene();
    generateReport($s);
    $s->viewer->post(REPORTS.'/RP-001/exports', ['format' => 'markdown'])->assertConflict();
    $s->lead->post(REPORTS.'/RP-001/approve', ['version' => 1])->assertOk();
    $s->viewer->post(REPORTS.'/RP-001/exports', ['format' => 'docx'])->assertUnprocessable();
    $s->outsider->post(REPORTS.'/RP-001/exports', ['format' => 'markdown'])->assertNotFound();

    foreach (['markdown' => 'md', 'pdf' => 'pdf'] as $format => $extension) {
        $job = $s->viewer->post(REPORTS.'/RP-001/exports', ['format' => $format])->assertStatus(202)->assertJsonPath('status', 'queued');
        $id = Json::string($job, 'id');
        $s->viewer->get(REPORTS."/RP-001/exports/{$id}/download")->assertConflict();
        Queue::assertPushed(GenerateReportExport::class, static fn (GenerateReportExport $j): bool => $j->exportId === $id);
        app()->call([new GenerateReportExport($id), 'handle']);
        app()->call([new GenerateReportExport($id), 'handle']);

        $done = $s->viewer->get(REPORTS."/RP-001/exports/{$id}")->assertOk()->assertJsonPath('status', 'succeeded');
        $file = $s->viewer->get(REPORTS."/RP-001/exports/{$id}/download")->assertOk()->assertHeader('X-Export-SHA256', Json::string($done, 'sha256'));
        $body = (string) $file->getContent();
        expect(hash('sha256', $body))->toBe($done->json('sha256'))->and(strlen($body))->toBe($done->json('size_bytes'));
        if ($format === 'pdf') {
            expect(substr($body, 0, 5))->toBe('%PDF-');
        } else {
            expect($body)->toContain('TLP:AMBER')->toContain('# INC-0001 Incident Report')->toContain('Backup account used[^')
                ->toContain(hash('sha256', 'EV-001'))->toContain('Approved by lead');
        }
        expect(Parsed::str(Parsed::lastAudit('report_exports', $id), 'sha256'))->toBe($done->json('sha256'));
    }
    expect(Api::rows($s->viewer->get(REPORTS.'/RP-001/exports')))->toHaveCount(2);
});

it('escapes everything it renders', function (): void {
    $s = reportScene();
    $s->analyst->post(TimelineScene::BASE.'/findings', ['statement' => 'Click [here](http://evil) <b>now</b> *x*', 'citations' => [['target' => 'EV-001', 'excerpt' => '<script>1</script>']]])->assertCreated();
    generateReport($s);
    $s->lead->post(REPORTS.'/RP-001/approve', ['version' => 1])->assertOk();
    $id = Json::string($s->lead->post(REPORTS.'/RP-001/exports', ['format' => 'markdown'])->assertStatus(202), 'id');
    app()->call([new GenerateReportExport($id), 'handle']);

    $body = (string) $s->lead->get(REPORTS."/RP-001/exports/{$id}/download")->getContent();
    expect($body)->toContain('Click \[here\]\(http://evil\) \<b\>now\</b\> \*x\*')->toContain('\<script\>1\</script\>');
    expect(str_contains($body, '<script>'))->toBeFalse();
});

it('works on a closed Incident, which is when a Report is usually made', function (): void {
    $s = reportScene();
    $s->lead->post(TimelineScene::BASE.'/status', ['status' => 'closed', 'version' => 1])->assertOk();

    generateReport($s);
    $s->lead->post(REPORTS.'/RP-001/approve', ['version' => 1])->assertOk();
    $s->viewer->post(REPORTS.'/RP-001/exports', ['format' => 'markdown'])->assertStatus(202);
    $s->analyst->post(TimelineScene::BASE.'/findings', ['statement' => 'Late'])->assertStatus(423);
});

it('footnotes the summary and every Finding narrative to the Citations behind them', function (): void {
    $s = reportScene();
    Incident::query()->where('code', 'INC-0001')->update(['summary' => 'Backup account abused']);
    $report = $s->analyst->post(REPORTS)->assertCreated();

    $own = Parsed::ints(Json::rows($report, 'content.findings')[0], 'footnotes');
    $summary = Parsed::ints(Json::row($report, 'content'), 'summary_footnotes');
    expect($summary)->not->toBeEmpty()->and(array_diff($own, $summary))->toBe([]);

    $s->lead->post(REPORTS.'/RP-001/approve', ['version' => 1])->assertOk();
    $id = Json::string($s->lead->post(REPORTS.'/RP-001/exports', ['format' => 'markdown'])->assertStatus(202), 'id');
    app()->call([new GenerateReportExport($id), 'handle']);
    $md = (string) $s->lead->get(REPORTS."/RP-001/exports/{$id}/download")->getContent();
    $mark = "[^{$own[0]}]";
    expect($md)->toContain("Backup account abused{$mark}")->toContain("About Backup account used{$mark}");
});

/**
 * Courses of Action in every state the Report has to sort.
 *
 * @return array<string, string> codes by role
 */
function reportActions(ObservationScene $s): array
{
    $cited = [['evidence' => 'EV-001', 'locator' => 'ticket 7']];

    return [
        'taken' => ActionScene::action($s, ['name' => 'Isolate fs-01', 'status' => 'done', 'done_at' => '2026-11-29T01:00:00Z', 'targets' => [['relation' => 'remediates', 'code' => 'HO-001']], 'citations' => $cited]),
        'bare' => ActionScene::action($s, ['name' => 'Reset passwords', 'status' => 'done']),
        'planned' => ActionScene::action($s, ['name' => 'Rebuild dc-01', 'owner' => 'analyst', 'due' => '2026-12-20', 'description' => 'From golden image']),
        'progress' => ActionScene::action($s, ['name' => 'Block domain', 'status' => 'in_progress']),
        'abandoned' => ActionScene::action($s, ['name' => 'Wipe', 'status' => 'abandoned']),
        'agent' => ActionScene::action($s, ['name' => 'Agent idea'], $s->agent),
    ];
}

it('lists accepted Supported done actions with footnotes and accepted open ones without, counting the rest', function (): void {
    $s = reportScene();
    $c = reportActions($s);
    $report = $s->analyst->post(REPORTS)->assertCreated();

    $taken = Json::rows($report, 'content.actions_taken');
    expect(array_column($taken, 'code'))->toBe([$c['taken']])->and($taken[0])->toMatchArray(['name' => 'Isolate fs-01', 'status' => 'done', 'done_at' => '2026-11-29T01:00:00Z'])
        ->and(Parsed::ints($taken[0], 'footnotes'))->not->toBeEmpty();
    expect(notesByNumber($report)[Parsed::ints($taken[0], 'footnotes')[0]])->toMatchArray(['reference' => 'EV-001', 'locator' => 'ticket 7']);
    $report->assertJsonPath('content.actions_taken.0.targets.0.code', 'HO-001');

    $open = Json::rows($report, 'content.outstanding_actions');
    expect(array_column($open, 'code'))->toBe([$c['planned'], $c['progress']])
        ->and($open[0])->toMatchArray(['owner' => 'analyst', 'due' => '2026-12-20', 'footnotes' => []])->and($open[1]['footnotes'])->toBe([]);
    $report->assertJsonPath('content.omitted.actions_not_supported', 1)->assertJsonPath('content.omitted.actions_abandoned', 1)->assertJsonPath('content.omitted.actions_unreviewed', 1);
});

it('leaves actions above the ceiling out and drops Observation targets above it', function (): void {
    $s = reportScene();
    $c = reportActions($s);
    CourseOfAction::query()->where('code', $c['planned'])->update(['tlp' => 'RED']);
    Observation::query()->where('code', 'HO-001')->update(['tlp' => 'RED']);
    $report = $s->analyst->post(REPORTS)->assertCreated();

    expect(array_column(Json::rows($report, 'content.outstanding_actions'), 'code'))->toBe([$c['progress']]);
    $report->assertJsonPath('content.actions_taken.0.targets', [])->assertJsonPath('content.omitted.above_ceiling', 1);
});

it('renders actions in Markdown and PDF, escaped', function (): void {
    $s = reportScene();
    ActionScene::action($s, ['name' => 'Fix <b>x</b>', 'status' => 'done', 'citations' => [['evidence' => 'EV-001']]]);
    ActionScene::action($s, ['name' => 'Later *plan*', 'due' => '2026-12-31']);
    generateReport($s);
    $s->lead->post(REPORTS.'/RP-001/approve', ['version' => 1])->assertOk();
    foreach (['markdown', 'pdf'] as $format) {
        $id = Json::string($s->lead->post(REPORTS.'/RP-001/exports', ['format' => $format])->assertStatus(202), 'id');
        app()->call([new GenerateReportExport($id), 'handle']);
        $body = (string) $s->lead->get(REPORTS."/RP-001/exports/{$id}/download")->getContent();
        if ($format === 'markdown') {
            expect($body)->toContain('## Actions taken')->toContain('Fix \<b\>x\</b\>')->toContain('## Outstanding actions')->toContain('Later \*plan\*')->toContain('due 2026-12-31');
        } else {
            expect($body)->toStartWith('%PDF');
        }
    }
    $doc = (new PdfRenderer)->document(IncidentReport::query()->firstOrFail(), IncidentReport::query()->firstOrFail()->document());
    expect($doc)->toContain('Actions taken')->toContain('Fix &lt;b&gt;x&lt;/b&gt;')->and(str_contains($doc, '<b>x</b>'))->toBeFalse();
});

it('lists accepted Supported Indicators within the ceiling in an appendix, footnoted, counting the rest', function (): void {
    $s = reportScene();
    $cited = [['evidence' => 'EV-001', 'locator' => 'line 3']];
    IndicatorScene::indicator($s, ['name' => 'Beacon <b>', 'pattern' => "[domain-name:value = 'a.example']", 'citations' => $cited, 'confidence' => 70, 'valid_until' => '2999-01-01T00:00:00Z']);
    IndicatorScene::indicator($s, ['name' => 'Bare', 'pattern' => "[domain-name:value = 'b.example']"]);
    IndicatorScene::indicator($s, ['name' => 'Agent', 'pattern' => "[domain-name:value = 'c.example']", 'citations' => $cited], $s->agent);
    IndicatorScene::indicator($s, ['name' => 'Red', 'pattern' => "[domain-name:value = 'd.example']", 'citations' => $cited]);
    Indicator::query()->where('name', 'Red')->update(['tlp' => 'RED']);
    $report = $s->analyst->post(REPORTS)->assertCreated();

    $rows = Json::rows($report, 'content.indicators');
    expect(array_column($rows, 'code'))->toBe(['IN-001'])->and($rows[0])->toMatchArray(['pattern_type' => 'stix', 'confidence' => 70])
        ->and(notesByNumber($report)[Parsed::ints($rows[0], 'footnotes')[0]])->toMatchArray(['reference' => 'EV-001', 'locator' => 'line 3']);
    $report->assertJsonPath('content.omitted.indicators_not_supported', 1)->assertJsonPath('content.omitted.indicators_unreviewed', 1)->assertJsonPath('content.omitted.above_ceiling', 1);

    $s->lead->post(REPORTS.'/RP-001/approve', ['version' => 1])->assertOk();
    $id = Json::string($s->lead->post(REPORTS.'/RP-001/exports', ['format' => 'markdown'])->assertStatus(202), 'id');
    app()->call([new GenerateReportExport($id), 'handle']);
    $md = (string) $s->lead->get(REPORTS."/RP-001/exports/{$id}/download")->getContent();
    expect($md)->toContain('## Appendix: Indicators')->toContain('Beacon \<b\>')->toContain("domain-name:value = 'a.example'");
    $doc = (new PdfRenderer)->document(IncidentReport::query()->firstOrFail(), IncidentReport::query()->firstOrFail()->document());
    expect($doc)->toContain('Appendix: Indicators')->toContain('Beacon &lt;b&gt;');
});

/**
 * @param  TestResponse<Response>  $report
 * @return list<string>
 */
function eventsOf(TestResponse $report): array
{
    return Json::column($report, 'code', 'content.timeline');
}

/**
 * @param  TestResponse<Response>  $preview
 * @return list<array<string, mixed>>
 */
function previewItems(TestResponse $preview, int $section): array
{
    return Json::rows($preview, "sections.{$section}.items");
}

it('lists every eligible item by section and defaults Events to all when none is Highlighted', function (): void {
    $s = reportScene();
    $preview = $s->analyst->post(REPORTS.'/selection')->assertOk();
    expect(previewItems($preview, 0))->toHaveCount(2)
        ->and(previewItems($preview, 1))->toHaveCount(1)
        ->and($preview->json('events_mode'))->toBe('all')
        ->and($preview->json('events_highlighted'))->toBe(0)
        ->and(array_column(previewItems($preview, 0), 'selected'))->toBe([true, true]);
});

it('defaults Events to the Highlighted ones when any exist, and says so', function (): void {
    $s = reportScene();
    TimelineScene::event($s, ['description' => 'Second', 'time' => '2026-11-28T04:00:00Z', 'citations' => [['evidence' => 'EV-001', 'locator' => 'line 5']]]);
    $s->analyst->post(TimelineScene::BASE.'/events/EVT-003/tags', ['name' => 'key'])->assertOk();
    $preview = $s->analyst->post(REPORTS.'/selection')->assertOk();
    expect($preview->json('events_mode'))->toBe('highlighted')->and($preview->json('events_total'))->toBe(2)
        ->and($preview->json('events_selected'))->toBe(1);
    $report = $s->analyst->post(REPORTS)->assertCreated();
    expect(eventsOf($report))->toBe(['EVT-003'])
        ->and($report->json('content.omitted.excluded_by_selection'))->toBe(1)
        ->and($report->json('content.selection.events_mode'))->toBe('highlighted');
    $all = $s->analyst->post(REPORTS, ['events' => 'all'])->assertCreated();
    expect(eventsOf($all))->toHaveCount(2)->and($all->json('content.omitted.excluded_by_selection'))->toBe(0);
});

it('leaves out unticked items, counts them and prints the count in the export', function (): void {
    $s = reportScene();
    $report = $s->analyst->post(REPORTS, ['exclude' => ['FD-001']])->assertCreated();
    $codes = Json::column($report, 'code', 'content.findings');
    expect($codes)->not->toContain('FD-001')->and($codes)->toHaveCount(1)
        ->and($report->json('content.omitted.excluded_by_selection'))->toBe(1)
        ->and($report->json('content.selection.excluded'))->toBe(['FD-001']);
    $stored = IncidentReport::query()->firstOrFail();
    expect((new MarkdownRenderer)->render($stored->load(['author', 'approver']), ReportContentData::from($stored->content)))
        ->toContain("Left out by the Lead's selection: 1");
});

it('refuses codes that are not eligible', function (): void {
    $s = reportScene();
    $s->analyst->post(REPORTS, ['exclude' => ['FD-002']])->assertUnprocessable()->assertJsonValidationErrors('exclude');
    $s->analyst->post(REPORTS, ['exclude' => ['NOPE-1']])->assertUnprocessable();
    expect(IncidentReport::query()->count())->toBe(0);
});

it('keeps an excluded record in the footnotes of an included Finding that cites it, and warns', function (): void {
    $s = reportScene();
    $s->analyst->post(TimelineScene::BASE.'/findings', ['statement' => 'Relies on logon', 'narrative' => 'x', 'citations' => [['target' => 'EVT-001']]])->assertCreated();
    $warn = $s->analyst->post(REPORTS.'/selection', ['exclude' => ['EVT-001']])->assertOk();
    expect(Json::column($warn, 'code', 'cited_but_excluded'))->toBe(['EVT-001']);
    $report = $s->analyst->post(REPORTS, ['exclude' => ['EVT-001']])->assertCreated();
    expect(eventsOf($report))->toBe([])
        ->and($report->json('content.selection.cited_but_excluded.0.code'))->toBe('EVT-001')
        ->and(Json::column($report, 'reference', 'content.footnotes'))->toContain('EVT-001');
});

it('prefills the step from the previous Report', function (): void {
    $s = reportScene();
    $s->analyst->post(REPORTS, ['exclude' => ['FD-001']])->assertCreated();
    $items = previewItems($s->analyst->post(REPORTS.'/selection')->assertOk(), 0);
    expect(array_column($items, 'selected', 'code')['FD-001'])->toBeFalse();
});

/** @param  TestResponse<Response>  $report */
function renderedMarkdown(TestResponse $report): string
{
    $stored = IncidentReport::query()->where('code', Json::string($report, 'code'))->firstOrFail();

    return (new MarkdownRenderer)->render($stored->load(['author', 'approver']), ReportContentData::from($stored->content));
}

/**
 * @param  TestResponse<Response>  $preview
 * @return list<string>
 */
function quickSelects(TestResponse $preview, int $section): array
{
    $out = [];
    foreach (Json::rows($preview, "sections.{$section}.quick") as $q) {
        $codes = is_array($q['codes']) ? implode(',', array_map(static fn (mixed $c): string => is_string($c) ? $c : '', $q['codes'])) : '';
        $out[] = (is_string($q['kind']) ? $q['kind'] : '').':'.(is_string($q['name']) ? $q['name'] : '').'='.$codes;
    }

    return $out;
}

it('prints Findings in the stored order, previews them in it and prefills it', function (): void {
    $s = reportScene();
    expect(Json::column($s->analyst->post(REPORTS)->assertCreated(), 'code', 'content.findings'))->toBe(['FD-001', 'FD-004']);
    $report = $s->analyst->post(REPORTS, ['finding_order' => ['FD-004', 'FD-001']])->assertCreated();
    expect(Json::column($report, 'code', 'content.findings'))->toBe(['FD-004', 'FD-001'])
        ->and($report->json('content.selection.finding_order'))->toBe(['FD-004', 'FD-001']);
    expect(array_column(previewItems($s->analyst->post(REPORTS.'/selection')->assertOk(), 0), 'code'))->toBe(['FD-004', 'FD-001']);
    $stored = IncidentReport::query()->orderByDesc('code')->firstOrFail();
    $md = (new MarkdownRenderer)->render($stored->load(['author', 'approver']), ReportContentData::from($stored->content));
    expect(strpos($md, 'FD-004'))->toBeLessThan((int) strpos($md, 'FD-001'));
});

it('keeps unlisted Findings after the listed ones, and refuses an ineligible code in the order', function (): void {
    $s = reportScene();
    $report = $s->analyst->post(REPORTS, ['finding_order' => ['FD-004']])->assertCreated();
    expect(Json::column($report, 'code', 'content.findings'))->toBe(['FD-004', 'FD-001']);
    $s->analyst->post(REPORTS, ['finding_order' => ['FD-002']])->assertUnprocessable()->assertJsonValidationErrors('finding_order');
});

it('lays Events out as a table with a Category column by default and under Category headings on request', function (): void {
    $s = reportScene();
    TimelineScene::event($s, ['description' => 'Contained', 'time' => '2026-11-28T04:00:00Z', 'category' => 'containment', 'citations' => [['evidence' => 'EV-001', 'locator' => 'line 5']]]);
    TimelineScene::event($s, ['description' => 'Early detection', 'time' => '2026-11-28T01:00:00Z', 'category' => 'detection', 'citations' => [['evidence' => 'EV-001', 'locator' => 'line 6']]]);
    TimelineScene::event($s, ['description' => 'Later detection', 'time' => '2026-11-28T05:00:00Z', 'category' => 'detection', 'citations' => [['evidence' => 'EV-001', 'locator' => 'line 7']]]);
    $table = $s->analyst->post(REPORTS, ['events' => 'all'])->assertCreated();
    expect($table->json('content.selection.events_layout'))->toBe('table')
        ->and(Json::column($table, 'category', 'content.timeline'))->toContain('detection', 'containment');
    $md = renderedMarkdown($table);
    expect($md)->toContain('| Time | Event | Category | Hosts |')->and($md)->not->toContain('### detection')
        ->and(strpos($md, 'Early detection'))->toBeLessThan((int) strpos($md, 'Contained'));

    $grouped = $s->analyst->post(REPORTS, ['events' => 'all', 'layout' => 'grouped'])->assertCreated();
    $md = renderedMarkdown($grouped);
    expect($grouped->json('content.selection.events_layout'))->toBe('grouped')
        ->and(str_contains($md, '| Time | Event |'))->toBeFalse()
        ->and(str_contains($md, '### containment') && str_contains($md, '### detection') && str_contains($md, '### No category'))->toBeTrue()
        ->and((int) strpos($md, 'Early detection') < (int) strpos($md, 'Later detection'))->toBeTrue()
        ->and((int) strpos($md, '### detection') < (int) strpos($md, 'Early detection'))->toBeTrue()
        ->and((int) strpos($md, '### No category') > (int) strpos($md, '### detection'))->toBeTrue();
    $stored = IncidentReport::query()->where('code', Json::string($grouped, 'code'))->firstOrFail();
    $pdf = (new PdfRenderer)->document($stored->load(['author', 'approver']), ReportContentData::from($stored->content));
    expect($pdf)->toContain('<h3>detection</h3>');
    expect(array_column(previewItems($s->analyst->post(REPORTS.'/selection')->assertOk(), 1), 'code'))->not->toBe([]);
    expect($s->analyst->post(REPORTS.'/selection')->assertOk()->json('events_layout'))->toBe('grouped');
    $s->analyst->post(REPORTS, ['layout' => 'wide'])->assertUnprocessable()->assertJsonValidationErrors('layout');
});

it('offers quick-selects by Tag and by saved filter within each section', function (): void {
    $s = reportScene();
    $s->analyst->post(TimelineScene::BASE.'/findings/FD-004/tags', ['name' => 'lateral'])->assertOk();
    $s->analyst->post(TimelineScene::BASE.'/filters', ['list' => 'findings', 'name' => 'Backups', 'query' => 'backup'])->assertCreated();
    $s->analyst->post(TimelineScene::BASE.'/filters', ['list' => 'findings', 'name' => 'Nothing', 'query' => 'zzzz'])->assertCreated();
    $s->analyst->post(TimelineScene::BASE.'/filters', ['list' => 'timeline', 'name' => 'Logons', 'filters' => ['filter' => 'logon']])->assertCreated();
    $preview = $s->analyst->post(REPORTS.'/selection')->assertOk();
    expect(quickSelects($preview, 0))->toBe(['tag:lateral=FD-004', 'saved_filter:Backups=FD-001'])
        ->and(quickSelects($preview, 1))->toBe(['saved_filter:Logons=EVT-001'])
        ->and(quickSelects($preview, 2))->toBe([]);
});
