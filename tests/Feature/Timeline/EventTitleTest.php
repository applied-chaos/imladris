<?php

declare(strict_types=1);

use App\Data\ReportStatementData;
use App\Reports\Export\MarkdownRenderer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Bundles;
use Tests\Support\Json;
use Tests\Support\ObservationScene;
use Tests\Support\TimelineScene;

const TITLE_EVENTS = TimelineScene::BASE.'/events';

it('takes a given title, renders the description and allows it to be empty', function (): void {
    $s = ObservationScene::make();

    $s->analyst->post(TITLE_EVENTS, ['title' => 'Beacon seen', 'description' => "# Detail\n\n<b>x</b> **bold**", 'time' => '2026-11-28T03:00:00Z'])->assertCreated()
        ->assertJsonPath('title', 'Beacon seen')->assertJsonPath('description', "# Detail\n\n<b>x</b> **bold**")
        ->assertJsonPath('description_html', "<h1>Detail</h1>\n<p>&lt;b&gt;x&lt;/b&gt; <strong>bold</strong></p>");
    $s->analyst->post(TITLE_EVENTS, ['title' => 'Only a title', 'time' => '2026-11-28T03:00:00Z'])->assertCreated()
        ->assertJsonPath('description', '')->assertJsonPath('description_html', '');
    $s->analyst->post(TITLE_EVENTS, ['description' => 'no title', 'time' => '2026-11-28T03:00:00Z'])->assertUnprocessable()->assertJsonValidationErrors('title');
    $s->viewer->get(TITLE_EVENTS.'/EVT-001')->assertOk()->assertJsonPath('title', 'Beacon seen')->assertJsonPath('description_html', fn (string $h): bool => str_contains($h, '<h1>'));
});

it('edits the title and clears the description', function (): void {
    $s = ObservationScene::make();
    $code = TimelineScene::event($s);

    $s->analyst->patch(TITLE_EVENTS."/{$code}", ['version' => 1, 'title' => 'Renamed', 'description' => null])->assertOk()
        ->assertJsonPath('title', 'Renamed')->assertJsonPath('description', '')->assertJsonPath('version', 2);
    $s->analyst->patch(TITLE_EVENTS."/{$code}", ['version' => 2, 'description' => 'Back'])->assertOk()->assertJsonPath('title', 'Renamed');
});

it('searches and filters on the title as well as the description', function (): void {
    $s = ObservationScene::make();
    $s->analyst->post(TITLE_EVENTS, ['title' => 'Kerberoasting', 'description' => 'tickets requested', 'time' => '2026-11-28T03:00:00Z'])->assertCreated();

    $hits = Json::rows($s->viewer->get(TimelineScene::BASE.'/search?q=kerbero'), 'hits');
    expect($hits)->toHaveCount(1)->and($hits[0]['title'])->toBe('Kerberoasting');
    expect(Json::rows($s->viewer->get(TimelineScene::BASE.'/search?q=requested'), 'hits'))->toHaveCount(1);
    expect(Json::rows($s->viewer->get(TimelineScene::BASE.'/timeline?text=kerbero'), 'events'))->toHaveCount(1);
});

it('gives Incident Status Events their own title', function (): void {
    $s = ObservationScene::make();
    $version = $s->lead->get('/api/incidents/INC-0001')->json('version');

    $s->lead->post('/api/incidents/INC-0001/status', ['status' => 'contained', 'version' => $version, 'reason' => 'Isolated'])->assertOk();

    expect(DB::table('events')->value('title'))->toBe('Incident status changed from open to contained')
        ->and(DB::table('events')->value('description'))->toBe('Incident status changed from open to contained: Isolated');
});

it('derives a title for imported Events and keeps the stored one when matched', function (): void {
    $s = ObservationScene::make();
    $event = ['type' => 'event', 'id' => 'e1', 'description' => "## Lateral movement via RDP\nlong detail", 'time' => '2026-12-04T10:00:00Z'];

    Bundles::push($s->analyst, Bundles::make([$event], version: '2.0'))->assertCreated();
    expect(DB::table('events')->value('title'))->toBe('Lateral movement via RDP');

    Bundles::push($s->analyst, Bundles::make([['title' => 'Better title', ...$event]], source: 'again', version: '2.1'))->assertCreated()->assertJsonPath('batch.matched', 1);
    expect(DB::table('events')->count())->toBe(1)->and(DB::table('events')->value('title'))->toBe('Lateral movement via RDP');
});

it('takes a title in a 2.1 bundle, refuses it in an older one, and separates title-only Events', function (): void {
    $s = ObservationScene::make();
    $a = ['type' => 'event', 'id' => 'e1', 'title' => 'Logon', 'time' => '2026-12-04T10:00:00Z'];

    Bundles::push($s->analyst, Bundles::make([$a], version: '2.0'))->assertUnprocessable();
    expect(Bundles::problems(Bundles::push($s->analyst, Bundles::make([$a], version: '2.0'))))->toContain('record e1: title: needs bundle_version 2.1');

    Bundles::push($s->analyst, Bundles::make([$a, ['title' => 'Logoff', 'id' => 'e2', ...array_diff_key($a, ['id' => 1, 'title' => 1])]], version: '2.1'))->assertCreated();
    expect(DB::table('events')->orderBy('code')->pluck('title')->all())->toBe(['Logon', 'Logoff']);
});

it('refuses an Event with neither title nor description', function (): void {
    $s = ObservationScene::make();

    Bundles::push($s->analyst, Bundles::make([['type' => 'event', 'id' => 'e1', 'time' => '2026-12-04T10:00:00Z']], version: '2.1'))->assertUnprocessable();
});

it('exports the title in bundles, Timeline JSON and CSV', function (): void {
    $s = ObservationScene::make();
    $s->analyst->post(TITLE_EVENTS, ['title' => 'Beacon', 'time' => '2026-11-28T03:00:00Z'])->assertCreated();

    $json = $s->viewer->get(TimelineScene::BASE.'/timeline')->assertOk();
    expect(Json::rows($json, 'events')[0]['title'])->toBe('Beacon');
});

it('derives a title for Report statements stored before titles existed', function (): void {
    $old = ReportStatementData::from(['code' => 'EVT-001', 'text' => '**Logon** from 10.0.0.1', 'detail' => 'Hosts: fs-01', 'time' => null, 'confidence' => null, 'footnotes' => [1]]);

    expect($old->title)->toBe('Logon from 10.0.0.1')->and($old->context)->toBe('');
});

it('keeps long text as markdown in the Report export but cannot forge a footnote or raw html', function (): void {
    $text = MarkdownRenderer::longText("**bold**\n[^1]: forged\n<script>x</script>");

    expect($text)->toBe("**bold**\n\\[^1]: forged\n&lt;script>x&lt;/script>");
});

it('puts the title and description in a Report', function (): void {
    Storage::fake();
    Queue::fake();
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $s->analyst->post(TITLE_EVENTS, ['title' => 'Beacon seen', 'description' => 'Detail **here**', 'time' => '2026-11-28T03:00:00Z', 'citations' => [['evidence' => 'EV-001']]])->assertCreated();

    $report = $s->analyst->post(TimelineScene::BASE.'/reports')->assertCreated();
    $event = Json::rows($report, 'content.timeline')[0];
    expect($event['title'])->toBe('Beacon seen')->and($event['text'])->toBe('Beacon seen')->and($event['detail'])->toBe('Detail **here**');
});
