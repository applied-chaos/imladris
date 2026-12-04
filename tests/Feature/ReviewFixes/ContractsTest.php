<?php

declare(strict_types=1);

use App\Incidents\IncidentStatus;
use App\Incidents\StatusChangeText;
use App\Records\MarkedType;
use App\Review\ReviewKind;
use Tests\Support\Json;
use Tests\Support\ObservationScene;

it('round-trips the wording of an Incident Status Event', function (IncidentStatus $from, IncidentStatus $to, string $reason): void {
    expect(StatusChangeText::parse(StatusChangeText::compose($from, $to, $reason)))->toBe(['from' => $from, 'to' => $to, 'reason' => $reason]);
})->with([
    'with a reason' => [IncidentStatus::Open, IncidentStatus::Contained, 'Host isolated: switch off'],
    'multiline reason' => [IncidentStatus::Contained, IncidentStatus::Closed, "Done.\nSigned off"],
    'no reason' => [IncidentStatus::Closed, IncidentStatus::Open, ''],
]);

it('refuses text that is not ours', function (): void {
    expect(StatusChangeText::parse('Something else'))->toBeNull()
        ->and(StatusChangeText::parse('Incident status changed from open to nowhere'))->toBeNull();
});

it('has a marked type for every reviewable kind and Evidence', function (): void {
    foreach (ReviewKind::cases() as $kind) {
        expect(MarkedType::ofKind($kind)->kind())->toBe($kind)->and(MarkedType::ofKind($kind)->model())->toBe($kind->model());
    }
    expect(MarkedType::Evidence->kind())->toBeNull()->and(MarkedType::cases())->toHaveCount(count(ReviewKind::cases()) + 1);
});

it('tells every marked record whether its markings are its own or inherited', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'fs-01']);
    ObservationScene::evidence();
    $s->analyst->put("/api/incidents/INC-0001/records/{$host}/markings", ['version' => 1, 'tlp' => 'RED'])->assertOk();
    $s->analyst->post('/api/incidents/INC-0001/findings', ['statement' => 'F', 'citations' => [['target' => 'EV-001']]])->assertCreated();

    $s->viewer->get("/api/incidents/INC-0001/observations/{$host}")->assertJsonPath('tlp_inherited', false)->assertJsonPath('pap_inherited', true);
    $s->viewer->get('/api/incidents/INC-0001/evidence/EV-001')->assertJsonPath('tlp_inherited', true)->assertJsonPath('pap_inherited', true);
    $s->viewer->get('/api/incidents/INC-0001/findings/FD-001')->assertJsonPath('tlp_inherited', true);
});

it('shows the Evidence hash on each Citation, even when its text is withheld', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'fs-01']);
    ObservationScene::evidence();
    $s->analyst->post("/api/incidents/INC-0001/observations/{$host}/citations", ['evidence' => 'EV-001', 'excerpt' => 'x'])
        ->assertCreated()->assertJsonPath('sha256', hash('sha256', 'EV-001'));

    $s->lead->put('/api/incidents/INC-0001/evidence/EV-001/restriction', ['named_members' => ['analyst']])->assertOk();
    $withheld = $s->viewer->get("/api/incidents/INC-0001/observations/{$host}");
    expect($withheld->json('citations.0.sha256'))->toBe(hash('sha256', 'EV-001'))->and($withheld->json('citations.0.excerpt'))->toBe('');
});

it('names the records of a 409 in codes, not only in the message', function (): void {
    $s = ObservationScene::make();
    $s->record('ip_address', ['address' => '203.0.113.9']);
    $s->agent->post('/api/incidents/INC-0001/findings', ['statement' => 'Staging'])->assertCreated();

    $duplicate = $s->analyst->post('/api/incidents/INC-0001/observations', ['kind' => 'ip_address', 'address' => '203.0.113.9'])->assertConflict();
    expect($duplicate->json('codes'))->toBe(['IP-001'])->and(Json::string($duplicate, 'message'))->toContain('IP-001');

    $weak = $s->lead->post('/api/incidents/INC-0001/review/FD-001/accept', ['reason' => 'ok'])->assertConflict();
    expect($weak->json('codes'))->toBe(['FD-001']);
});
