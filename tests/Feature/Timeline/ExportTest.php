<?php

declare(strict_types=1);

use App\Data\TimelineColumnData;
use App\Incidents\Incident;
use App\Jobs\GenerateTimelineExport;
use App\Timeline\Columns;
use App\Timeline\Export\CitedEvidence;
use App\Timeline\Export\ExportContext;
use App\Timeline\Export\ExportOptions;
use App\Timeline\Export\PdfRenderer;
use App\Timeline\Timeline;
use App\Timeline\TimelineExport;
use App\Timeline\TimelineExports;
use App\Timeline\TimelineFilter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Json;
use Tests\Support\ObservationScene;
use Tests\Support\TimelineScene;

const EXPORTS = TimelineScene::BASE.'/timeline/exports';

/**
 * Two Events (one with a quote from Evidence, one by an Agent) on a Host whose clock runs 60s slow.
 *
 * @return array{0: ObservationScene}
 */
function exportableIncident(): array
{
    Storage::fake();
    Queue::fake();
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $s->record('host', ['name' => 'fs-01']);
    TimelineScene::skew($s, 'HO-001', 60)->assertOk();
    TimelineScene::event($s, [
        'description' => 'Logon, "quoted"', 'time' => '2026-11-28T02:00:00Z', 'original_timestamp' => '28/11 04:00', 'source_zone' => '+02:00', 'observations' => ['HO-001'],
        'citations' => [['evidence' => 'EV-001', 'locator' => 'line 4', 'excerpt' => 'logon ok']],
    ]);
    TimelineScene::event($s, ['description' => '=HYPERLINK("http://evil")', 'time' => '2026-11-28T03:00:00Z'], $s->agent);

    return [$s];
}

/** Runs the queued job the way Horizon would. */
function runExport(string $id): void
{
    Queue::assertPushed(GenerateTimelineExport::class, static fn (GenerateTimelineExport $job): bool => $job->exportId === $id);
    app()->call([new GenerateTimelineExport($id), 'handle']);
}

/** @param  array<string, mixed>  $body */
function requestExport(ObservationScene $s, array $body): string
{
    return Json::string($s->viewer->post(EXPORTS, $body)->assertStatus(202)->assertJsonPath('status', 'queued')->assertJsonPath('sha256', null), 'id');
}

/** @return TestResponse<Response> */
function download(ObservationScene $s, string $id): TestResponse
{
    return $s->viewer->get(EXPORTS."/{$id}/download")->assertOk();
}

it('queues the export as a job and answers with its reference', function (): void {
    [$s] = exportableIncident();

    $id = requestExport($s, ['format' => 'csv']);

    Queue::assertPushed(GenerateTimelineExport::class, 1);
    $s->viewer->get(EXPORTS."/{$id}")->assertOk()->assertJsonPath('status', 'queued')->assertJsonPath('format', 'csv')->assertJsonPath('exported_by', 'viewer')->assertJsonPath('event_count', null);
    $s->viewer->get(EXPORTS."/{$id}/download")->assertConflict();
});

it('exports CSV with Clock Skew applied, original timestamps on request, and formulas defused', function (): void {
    [$s] = exportableIncident();
    $id = requestExport($s, ['format' => 'csv', 'include_original' => true, 'columns' => ['event', 'description', 'host', 'citations', 'review_state']]);

    runExport($id);

    $s->viewer->get(EXPORTS."/{$id}")->assertJsonPath('status', 'succeeded')->assertJsonPath('event_count', 2)->assertJsonPath('error', null);
    $file = download($s, $id);
    $rows = array_map(static fn (string $line): array => str_getcsv($line, ',', '"', '\\'), explode("\r\n", trim((string) $file->getContent())));
    expect($rows[0])->toBe(['Time', 'Event', 'Description', 'Host', 'Citations', 'Review State', 'Recorded time (UTC, no skew)', 'Skew (seconds)', 'Original timestamp', 'Source zone'])
        ->and($rows[1][0])->toBe('2026-11-28T02:01:00Z')->and($rows[1][1])->toBe('EVT-001')->and($rows[1][2])->toBe('Logon, "quoted"')->and($rows[1][3])->toBe('HO-001 fs-01')
        ->and($rows[1][4])->toBe('EV-001 sha256:'.hash('sha256', 'EV-001'))->and($rows[1][6])->toBe('2026-11-28T02:00:00Z')->and($rows[1][7])->toBe('60')->and($rows[1][8])->toBe('28/11 04:00')->and($rows[1][9])->toBe("'+02:00")
        ->and($rows[2][2])->toBe('\'=HYPERLINK("http://evil")')->and($rows[2][5])->toBe('proposed')->and($rows[2][7])->toBe('0');
    $file->assertHeader('Content-Type', 'text/csv; charset=utf-8')->assertHeader('X-Content-Type-Options', 'nosniff');
});

it('exports JSON with the filter, Citations and Clock Skew', function (): void {
    [$s] = exportableIncident();
    $id = requestExport($s, ['format' => 'json', 'filters' => ['host' => ['HO-001']]]);

    runExport($id);

    $doc = download($s, $id);
    expect($doc->json('incident'))->toBe(['code' => 'INC-0001', 'title' => 'Finance intrusion'])->and($doc->json('matched'))->toBe(1)->and($doc->json('total'))->toBe(2)
        ->and($doc->json('filter.host'))->toBe(['HO-001'])->and($doc->json('events.0.time'))->toBe('2026-11-28T02:01:00Z')->and($doc->json('events.0.clock_skew.offset_seconds'))->toBe(60)
        ->and($doc->json('events.0.citations.0.excerpt'))->toBe('logon ok')->and($doc->json('events.0.citations.0.sha256'))->toBe(hash('sha256', 'EV-001'));
});

it('exports every Event of the chosen kinds', function (): void {
    [$s] = exportableIncident();
    $id = requestExport($s, ['format' => 'json', 'filters' => ['kind' => ['authentication', 'network']]]);

    runExport($id);

    $doc = download($s, $id);
    expect($doc->json('filter.kind'))->toBe(['authentication', 'network'])->and($doc->json('matched'))->toBe(count(Json::rows($doc, 'events')));
    $s->analyst->post(TimelineScene::BASE.'/timeline/exports', ['format' => 'json', 'filters' => ['kind' => 'authentication']])->assertStatus(202);
});

it('exports a PDF', function (): void {
    [$s] = exportableIncident();
    $id = requestExport($s, ['format' => 'pdf', 'include_original' => true]);

    runExport($id);

    $file = download($s, $id)->assertHeader('Content-Type', 'application/pdf');
    expect(substr((string) $file->getContent(), 0, 5))->toBe('%PDF-')->and(strlen((string) $file->getContent()))->toBeGreaterThan(1000);
});

it('records the file\'s SHA-256, size and event count on the export and in the audit log', function (): void {
    [$s] = exportableIncident();
    $id = requestExport($s, ['format' => 'json']);
    runExport($id);

    $content = (string) download($s, $id)->getContent();
    $done = $s->viewer->get(EXPORTS."/{$id}")->assertJsonPath('sha256', hash('sha256', $content))->assertJsonPath('size_bytes', strlen($content))->assertJsonPath('event_count', 2);
    download($s, $id)->assertHeader('X-Export-SHA256', hash('sha256', $content));
    expect($done->json('finished_at'))->toBeString();

    $audited = DB::table('audit_log')->where('entity_type', 'timeline_exports')->where('entity_id', $id)->orderBy('sequence')->get();
    expect($audited->pluck('action')->all())->toBe(['created', 'updated', 'updated']);
    $last = $audited->last();
    assert($last !== null && is_string($last->after));
    expect(json_decode($last->after, true, 512, JSON_THROW_ON_ERROR))->toMatchArray(['sha256' => hash('sha256', $content), 'status' => 'succeeded', 'format' => 'json']);
    $s->viewer->get(TimelineScene::BASE.'/audit')->assertOk();
});

it('is safe to run twice: a finished export is left alone, and a crash after rendering converges', function (): void {
    [$s] = exportableIncident();
    $id = requestExport($s, ['format' => 'csv']);
    runExport($id);
    $before = $s->viewer->get(EXPORTS."/{$id}")->json();

    app(TimelineExports::class)->generate($id);
    expect($s->viewer->get(EXPORTS."/{$id}")->json())->toBe($before);

    $second = requestExport($s, ['format' => 'csv']);
    DB::table('timeline_exports')->where('id', $second)->update(['status' => 'running']);
    Storage::put("timeline-exports/{$second}.csv", 'half written');
    app(TimelineExports::class)->generate($second);
    $s->viewer->get(EXPORTS."/{$second}")->assertJsonPath('status', 'succeeded');
    expect((string) download($s, $second)->getContent())->toContain('EVT-001');
});

it('marks an export failed when the job gives up, and never again changes it', function (): void {
    [$s] = exportableIncident();
    $id = requestExport($s, ['format' => 'csv']);

    (new GenerateTimelineExport($id))->failed(new RuntimeException('boom'));

    $s->viewer->get(EXPORTS."/{$id}")->assertJsonPath('status', 'failed')->assertJsonPath('error', 'The export stopped unexpectedly; request it again');
    $s->viewer->get(EXPORTS."/{$id}/download")->assertConflict();
    app(TimelineExports::class)->generate($id);
    $s->viewer->get(EXPORTS."/{$id}")->assertJsonPath('status', 'failed');
});

it('applies the filter and leaves out proposed Events on request', function (): void {
    [$s] = exportableIncident();
    $id = requestExport($s, ['format' => 'json', 'include_proposed' => false]);
    runExport($id);
    $doc = download($s, $id);

    expect($doc->json('matched'))->toBe(1)->and($doc->json('events.0.code'))->toBe('EVT-001');
    $s->viewer->get(EXPORTS."/{$id}")->assertJsonPath('event_count', 1);
});

it('counts Citations instead of listing Evidence when asked', function (): void {
    [$s] = exportableIncident();
    $id = requestExport($s, ['format' => 'csv', 'include_citations' => false, 'columns' => ['event', 'citations']]);
    runExport($id);

    $csv = (string) download($s, $id)->getContent();
    expect($csv)->toContain("EVT-001,1\r\n")->and(str_contains($csv, 'sha256:'))->toBeFalse();
});

it('never exports Restricted Evidence, not even its code, and counts it as left out', function (): void {
    [$s] = exportableIncident();
    $s->lead->put(TimelineScene::BASE.'/evidence/EV-001/restriction', ['named_members' => ['analyst']])->assertOk();
    $json = requestExport($s, ['format' => 'json']);
    runExport($json);

    $doc = download($s, $json);
    expect($doc->json('events.0.citations'))->toBe([])->and($doc->json('omitted'))->toBe(1)
        ->and(str_contains((string) $doc->getContent(), hash('sha256', 'EV-001')))->toBeFalse();
    $s->viewer->get(EXPORTS."/{$json}")->assertJsonPath('omitted_above_ceiling', 1);
});

it('leaves out Events above the Export Ceiling and says how many; the Incident default is the ceiling when none is given', function (): void {
    [$s] = exportableIncident();
    $s->analyst->put(TimelineScene::BASE.'/records/EVT-001/markings', ['version' => 1, 'tlp' => 'RED'])->assertOk();

    $default = requestExport($s, ['format' => 'json']);
    runExport($default);
    $green = requestExport($s, ['format' => 'json', 'ceiling' => 'GREEN']);
    runExport($green);
    $red = requestExport($s, ['format' => 'json', 'ceiling' => 'RED']);
    runExport($red);

    expect(download($s, $default)->json('events.*.code'))->toBe(['EVT-002'])->and(download($s, $default)->json('ceiling'))->toBe('AMBER')->and(download($s, $default)->json('omitted'))->toBe(1)
        ->and(download($s, $green)->json('events'))->toBe([])->and(download($s, $green)->json('omitted'))->toBe(2)
        ->and(download($s, $red)->json('events.*.code'))->toBe(['EVT-001', 'EVT-002'])->and(download($s, $red)->json('omitted'))->toBe(0);
    $s->viewer->get(EXPORTS."/{$green}")->assertJsonPath('ceiling', 'GREEN')->assertJsonPath('omitted_above_ceiling', 2)->assertJsonPath('event_count', 0);
    $s->viewer->post(EXPORTS, ['format' => 'json', 'ceiling' => 'PURPLE'])->assertUnprocessable();
});

it('leaves out linked Observations, Clock Skews and Evidence above the ceiling from the Events it keeps', function (): void {
    [$s] = exportableIncident();
    $s->analyst->put(TimelineScene::BASE.'/records/HO-001/markings', ['version' => 1, 'tlp' => 'RED'])->assertOk();
    $s->analyst->put(TimelineScene::BASE.'/records/CS-001/markings', ['version' => 1, 'tlp' => 'RED'])->assertOk();
    $s->analyst->put(TimelineScene::BASE.'/records/EV-001/markings', ['version' => 1, 'tlp' => 'RED'])->assertOk();

    $id = requestExport($s, ['format' => 'json', 'ceiling' => 'AMBER']);
    runExport($id);

    $event = Json::row(download($s, $id), 'events.0');
    expect($event['code'])->toBe('EVT-001')->and($event['observations'])->toBe([])->and($event['clock_skew'])->toBeNull()->and($event['citations'])->toBe([])
        ->and(download($s, $id)->json('omitted'))->toBe(3);
});

it('applies the ceiling to a CSV export too', function (): void {
    [$s] = exportableIncident();
    $s->analyst->put(TimelineScene::BASE.'/records/EVT-001/markings', ['version' => 1, 'tlp' => 'RED'])->assertOk();
    $csv = requestExport($s, ['format' => 'csv']);
    runExport($csv);

    expect(str_contains((string) download($s, $csv)->getContent(), 'EVT-001'))->toBeFalse();
});

it('escapes everything it puts in the PDF', function (): void {
    [$s] = exportableIncident();
    $s->analyst->patch(TimelineScene::BASE.'/events/EVT-001', ['version' => 1, 'title' => '<b>Bold</b> title', 'description' => "<script>alert(1)</script> & <img src=\"http://evil/x.png\">\n\n**strong** [x](javascript:alert(1))"])->assertOk();
    $id = requestExport($s, ['format' => 'pdf', 'columns' => ['time', 'event', 'title', 'description']]);
    runExport($id);
    $export = TimelineExport::query()->findOrFail($id);
    $incident = Incident::query()->where('code', 'INC-0001')->firstOrFail();
    ['total' => $total, 'events' => $events] = app(Timeline::class)->matching($incident, TimelineFilter::fromInput([]));
    $columns = array_map(static fn (string $k): TimelineColumnData => new TimelineColumnData($k, Columns::LABELS[$k]), $export->columns);

    $html = (new PdfRenderer)->document(new ExportContext('INC-0001', '<i>Title</i>', now()->toImmutable(), 'viewer', 'none', [], new ExportOptions, $columns, $total, $events, [
        'EVT-001' => [new CitedEvidence('EV-001', 'ab', 'supports', '<b>l</b>', '<u>quote</u>')],
    ]));

    foreach (['<script>', '<img', '<u>quote', '<i>Title'] as $raw) {
        expect(str_contains($html, $raw))->toBeFalse();
    }
    expect($html)->toContain('&lt;script&gt;alert(1)&lt;/script&gt; &amp; &lt;img')->toContain('&lt;u&gt;quote&lt;/u&gt;')->toContain('&lt;i&gt;Title&lt;/i&gt;')->toContain('&lt;b&gt;Bold&lt;/b&gt; title')->toContain('<strong>strong</strong>');
    expect(str_contains($html, 'javascript:'))->toBeFalse();
});

it('validates the request', function (): void {
    [$s] = exportableIncident();

    foreach ([[], ['format' => 'xml'], ['format' => 'csv', 'columns' => ['nope']], ['format' => 'csv', 'filters' => ['kind' => 'dance']], ['format' => 'csv', 'include_original' => 'maybe']] as $body) {
        $s->viewer->post(EXPORTS, $body)->assertUnprocessable();
    }
    expect(DB::table('timeline_exports')->count())->toBe(0);
});

it('lists exports newest first and shares them among members only', function (): void {
    [$s] = exportableIncident();
    $first = requestExport($s, ['format' => 'csv']);
    $second = requestExport($s, ['format' => 'json']);

    $list = $s->analyst->get(EXPORTS)->assertOk();
    expect(Json::column($list, 'id'))->toBe([$second, $first]);
    $s->analyst->get(EXPORTS.'?limit=1')->assertJsonCount(1);
    $s->analyst->get(EXPORTS.'?limit=0')->assertUnprocessable();
    $s->outsider->get(EXPORTS)->assertNotFound();
    $s->outsider->post(EXPORTS, ['format' => 'csv'])->assertNotFound();
    $s->outsider->get(EXPORTS."/{$first}")->assertNotFound();
    $s->outsider->get(EXPORTS."/{$first}/download")->assertNotFound();
    $s->viewer->get(EXPORTS.'/'.Str::uuid()->toString())->assertNotFound();
});

it('offers Tags and Category columns in CSV and JSON', function (): void {
    [$s] = exportableIncident();
    $s->analyst->patch(TimelineScene::BASE.'/events/EVT-001', ['version' => 1, 'category' => 'detection'])->assertOk();
    $s->analyst->post(TimelineScene::BASE.'/events/EVT-001/tags', ['name' => 'legal'])->assertOk();
    $s->analyst->post(TimelineScene::BASE.'/events/EVT-001/tags', ['name' => 'key'])->assertOk();

    $csv = requestExport($s, ['format' => 'csv', 'columns' => ['event', 'category', 'tags']]);
    runExport($csv);
    $rows = array_map(static fn (string $line): array => str_getcsv($line, ',', '"', '\\'), explode("\r\n", trim((string) download($s, $csv)->getContent())));
    expect($rows[0])->toBe(['Time', 'Event', 'Category', 'Tags'])->and($rows[1])->toBe(['2026-11-28T02:01:00Z', 'EVT-001', 'detection', 'key; legal'])
        ->and($rows[2][2])->toBe('')->and($rows[2][3])->toBe('');

    $json = requestExport($s, ['format' => 'json']);
    runExport($json);
    expect(download($s, $json)->json('events.0.category'))->toBe('detection')->and(download($s, $json)->json('events.0.tags'))->toBe(['key', 'legal']);

    $pdf = requestExport($s, ['format' => 'pdf', 'columns' => ['event', 'category', 'tags']]);
    runExport($pdf);
    expect(Str::startsWith((string) download($s, $pdf)->getContent(), '%PDF'))->toBeTrue();
});
