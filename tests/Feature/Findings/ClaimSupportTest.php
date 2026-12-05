<?php

declare(strict_types=1);

use App\Observations\Observation;
use App\Observations\Verdict;
use App\Records\ReviewState;
use App\ReferenceData\ReferenceLink;
use Tests\Support\Json;
use Tests\Support\ObservationScene;

const CLAIM_FINDINGS = '/api/incidents/INC-0001/findings';
const CLAIM_BASE = '/api/incidents/INC-0001';

/** @return array{0: ObservationScene, 1: string, 2: string} a scene with a Domain Name and an IP Address */
function claimScene(): array
{
    $s = ObservationScene::make();
    ObservationScene::evidence();

    return [$s, $s->record('domain_name', ['name' => 'evil.example']), $s->record('ip_address', ['address' => '203.0.113.9'])];
}

it('supports a Finding through a Relationship that cites Evidence, and breaks when that Citation is withdrawn', function (): void {
    [$s, $d, $ip] = claimScene();
    $made = $s->analyst->post(CLAIM_BASE.'/relationships', ['type' => 'resolves-to', 'source' => $d, 'target' => $ip, 'citations' => [['evidence' => 'EV-001']]])->assertCreated();
    $s->analyst->post(CLAIM_FINDINGS, ['statement' => 'C2 resolves here', 'citations' => [['target' => 'RL-001']]])->assertCreated()->assertJsonPath('supported', true);

    $s->analyst->delete(CLAIM_BASE.'/relationships/RL-001/citations/'.Json::string($made, 'citations.0.id').'?version=1')->assertNoContent();
    $s->viewer->get(CLAIM_FINDINGS.'/FD-001')->assertJsonPath('supported', false)->assertJsonPath('support.problems.0.kind', 'no_evidence')->assertJsonPath('support.problems.0.path', ['FD-001', 'RL-001']);
});

it('breaks a Finding that relies on a Relationship whose Observation is rejected', function (): void {
    [$s, $d, $ip] = claimScene();
    $s->analyst->post(CLAIM_BASE.'/relationships', ['type' => 'resolves-to', 'source' => $d, 'target' => $ip, 'citations' => [['evidence' => 'EV-001']]])->assertCreated();
    $s->analyst->post(CLAIM_FINDINGS, ['statement' => 'C2 resolves here', 'citations' => [['target' => 'RL-001']]])->assertCreated()->assertJsonPath('supported', true);

    Observation::query()->where('code', $d)->update(['review_state' => ReviewState::Rejected]);
    $s->viewer->get(CLAIM_FINDINGS.'/FD-001')->assertJsonPath('supported', false)->assertJsonPath('support.problems.0.kind', 'rejected');
});

it('lets a Finding cite a Verdict and follows the Verdict to its Evidence', function (): void {
    [$s, , $ip] = claimScene();
    $s->analyst->post(CLAIM_BASE."/observations/{$ip}/verdicts", ['verdict' => 'malicious', 'citations' => [['evidence' => 'EV-001']]])->assertCreated();

    $s->analyst->post(CLAIM_FINDINGS, ['statement' => 'Scanner is hostile', 'citations' => [['target' => 'VD-001']]])->assertCreated()
        ->assertJsonPath('supported', true)->assertJsonPath('citations.0.kind', 'verdict')->assertJsonPath('support.tree.children.0.children.0.end', 'evidence');
    $s->analyst->post(CLAIM_FINDINGS, ['statement' => 'No such', 'citations' => [['target' => 'VD-099']]])->assertUnprocessable();
});

it('breaks a Finding when its Verdict is rejected, is on a rejected Observation, or is only proposed', function (): void {
    [$s, , $ip] = claimScene();
    $s->analyst->post(CLAIM_BASE."/observations/{$ip}/verdicts", ['verdict' => 'malicious', 'citations' => [['evidence' => 'EV-001']]])->assertCreated();
    $s->analyst->post(CLAIM_FINDINGS, ['statement' => 'Scanner is hostile', 'citations' => [['target' => 'EV-001'], ['target' => 'VD-001']]])->assertCreated();

    Verdict::query()->where('code', 'VD-001')->update(['review_state' => ReviewState::Proposed]);
    $s->viewer->get(CLAIM_FINDINGS.'/FD-001')->assertJsonPath('supported', true)->assertJsonPath('support.counted_links', 1);

    Verdict::query()->where('code', 'VD-001')->update(['review_state' => ReviewState::Rejected]);
    $s->viewer->get(CLAIM_FINDINGS.'/FD-001')->assertJsonPath('supported', false)->assertJsonPath('support.problems.0.kind', 'rejected');

    Verdict::query()->where('code', 'VD-001')->update(['review_state' => ReviewState::Accepted]);
    $s->viewer->get(CLAIM_FINDINGS.'/FD-001')->assertJsonPath('supported', true);
    Observation::query()->where('code', $ip)->update(['review_state' => ReviewState::Rejected]);
    $s->viewer->get(CLAIM_FINDINGS.'/FD-001')->assertJsonPath('supported', false)->assertJsonPath('support.problems.0.kind', 'rejected');
});

it('drops a withdrawn Verdict from a Finding without breaking its other Evidence', function (): void {
    [$s, , $ip] = claimScene();
    $s->analyst->post(CLAIM_BASE."/observations/{$ip}/verdicts", ['verdict' => 'malicious', 'citations' => [['evidence' => 'EV-001']]])->assertCreated();
    $s->analyst->post(CLAIM_FINDINGS, ['statement' => 'Scanner is hostile', 'citations' => [['target' => 'EV-001'], ['target' => 'VD-001']]])->assertCreated();

    $s->analyst->delete(CLAIM_BASE.'/verdicts/VD-001?version=1')->assertNoContent();
    $s->viewer->get(CLAIM_FINDINGS.'/FD-001')->assertJsonPath('supported', true)->assertJsonCount(1, 'citations');
});

it('supports a Finding through a Reference Link and does not count one an Agent proposed', function (): void {
    [$s] = claimScene();
    $s->lead->post('/api/reference-data', ['kind' => 'attack_pattern', 'name' => 'Phishing', 'external_id' => 'T1566'])->assertCreated();
    $s->lead->post('/api/reference-data', ['kind' => 'intrusion_set', 'name' => 'Grey Heron'])->assertCreated();
    $ta = $s->record('threat_actor', ['name' => 'HERON-7']);
    $s->analyst->post(CLAIM_BASE.'/reference-links', ['type' => 'uses', 'source' => $ta, 'reference' => 'T1566', 'citations' => [['evidence' => 'EV-001']]])->assertCreated();
    $s->agent->post(CLAIM_BASE.'/reference-links', ['type' => 'attributed-to', 'source' => $ta, 'reference' => 'REF-IS-01', 'citations' => [['evidence' => 'EV-001']]])->assertCreated();

    $s->analyst->post(CLAIM_FINDINGS, ['statement' => 'Phishing entry', 'citations' => [['target' => 'LK-001']]])->assertCreated()->assertJsonPath('supported', true);
    $s->analyst->post(CLAIM_FINDINGS, ['statement' => 'Attributed', 'citations' => [['target' => 'LK-002']]])->assertCreated()
        ->assertJsonPath('supported', false)->assertJsonPath('support.counted_links', 0);

    ReferenceLink::query()->where('code', 'LK-001')->update(['review_state' => ReviewState::Rejected]);
    $s->viewer->get(CLAIM_FINDINGS.'/FD-001')->assertJsonPath('supported', false)->assertJsonPath('support.problems.0.kind', 'rejected');
    ReferenceLink::query()->where('code', 'LK-001')->update(['review_state' => ReviewState::Accepted]);
    Observation::query()->where('code', $ta)->update(['review_state' => ReviewState::Rejected]);
    $s->viewer->get(CLAIM_FINDINGS.'/FD-001')->assertJsonPath('supported', false);
});

it('supports a Finding through a targets link only while it is accepted, and queues an Agent one for review', function (): void {
    [$s] = claimScene();
    $s->lead->post('/api/reference-data', ['kind' => 'vulnerability', 'name' => 'SMBGhost', 'external_id' => 'CVE-2020-0796'])->assertCreated();
    $ta = $s->record('threat_actor', ['name' => 'HERON-7']);
    $s->analyst->post(CLAIM_BASE.'/reference-links', ['type' => 'targets', 'source' => $ta, 'reference' => 'CVE-2020-0796', 'citations' => [['evidence' => 'EV-001']]])->assertCreated();
    $s->agent->post(CLAIM_BASE.'/reference-links', ['type' => 'targets', 'source' => $s->record('threat_actor', ['name' => 'HERON-8']), 'reference' => 'CVE-2020-0796', 'citations' => [['evidence' => 'EV-001']]])->assertCreated();

    $s->analyst->post(CLAIM_FINDINGS, ['statement' => 'Targets SMB', 'citations' => [['target' => 'LK-001']]])->assertCreated()->assertJsonPath('supported', true);
    $s->analyst->post(CLAIM_FINDINGS, ['statement' => 'Agent says so', 'citations' => [['target' => 'LK-002']]])->assertCreated()->assertJsonPath('supported', false);
    expect(Json::column($s->get('review?kind=reference_link'), 'code', 'items'))->toContain('LK-002');

    ReferenceLink::query()->where('code', 'LK-001')->update(['review_state' => ReviewState::Rejected]);
    $s->viewer->get(CLAIM_FINDINGS.'/FD-001')->assertJsonPath('supported', false);
});
