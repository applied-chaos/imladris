<?php

declare(strict_types=1);

use App\Models\Principal;
use Illuminate\Http\UploadedFile;
use Tests\Support\Api;
use Tests\Support\Parsed;

const EV = '/api/incidents/INC-0001/evidence/EV-001';

/**
 * Lead "lead" (Incident creator), analysts ann and bob, viewer vic, plus a second Lead "lee"; EV-001 uploaded by ann.
 *
 * @return array<string, Api>
 */
function restrictedScene(): array
{
    $scene = evidenceScene();
    foreach (['bob' => 'analyst', 'lee' => 'lead'] as $name => $role) {
        Principal::factory()->create(['username' => $name]);
        Api::as(Principal::query()->where('username', 'lead')->firstOrFail())
            ->post('/api/incidents/INC-0001/members', ['username' => $name, 'role' => $role])->assertCreated();
    }
    $scene['analyst']->postFile('/api/incidents/INC-0001/evidence', [
        ...evidenceMeta(), 'file' => UploadedFile::fake()->createWithContent('vpn.log', LOG),
    ])->assertCreated();

    return [
        ...$scene,
        'lead' => Api::as(Principal::query()->where('username', 'lead')->firstOrFail()),
        'lee' => Api::as(Principal::query()->where('username', 'lee')->firstOrFail()),
        'bob' => Api::as(Principal::query()->where('username', 'bob')->firstOrFail()),
    ];
}

/** @param list<string> $names */
function restrictTo(Api $lead, array $names): void
{
    $lead->put(EV.'/restriction', ['named_members' => $names])->assertOk();
}

function versionOf(Api $api, string $username): int
{
    foreach (Api::rows($api->get('/api/incidents/INC-0001/members')) as $member) {
        if ($member['username'] === $username && is_int($member['version'])) {
            return $member['version'];
        }
    }

    throw new LogicException("{$username} is not a member");
}

/** @return list<mixed> */
function custodyOf(Api $api): array
{
    return array_column(Api::rows($api->get(EV.'/custody')), 'action');
}

it('shows members who are not named only that the item exists and its hash', function (): void {
    ['lead' => $lead, 'analyst' => $ann, 'viewer' => $vic, 'bob' => $bob] = restrictedScene();
    restrictTo($lead, ['ann']);

    $stub = Parsed::decode((string) $vic->get(EV)->assertOk()->getContent());
    expect($stub)->toMatchArray(['view' => 'restricted', 'code' => 'EV-001', 'sha256' => hash('sha256', LOG), 'named_members' => []])
        ->and(array_keys($stub))->toBe(['view', 'code', 'sha256', 'leads', 'named_members']);
    $ann->get(EV)->assertOk()->assertJson(['view' => 'full', 'restricted' => true, 'named_members' => ['ann'], 'title' => 'VPN authentication log']);
    $bob->get(EV.'/content')->assertForbidden();
    $bob->get(EV.'/preview')->assertForbidden();
    $bob->post(EV.'/verify')->assertForbidden();
    $bob->post(EV.'/custody', ['action' => 'exported', 'detail' => 'to counsel'])->assertForbidden();
    expect($ann->get(EV.'/content')->streamedContent())->toBe(LOG)
        ->and(array_column(Api::rows($vic->get('/api/incidents/INC-0001/evidence')), 'view'))->toBe(['restricted']);
});

it('lets a Lead who is not named manage access, see the names, but not the content', function (): void {
    ['lead' => $lead, 'lee' => $lee] = restrictedScene();
    restrictTo($lead, ['ann']);

    $lee->get(EV)->assertJson(['view' => 'restricted', 'named_members' => ['ann'], 'leads' => ['lead', 'lee']]);
    $lee->get(EV.'/content')->assertForbidden();
});

it('replaces the named list as a whole, refuses an empty one and non-members, and is Lead only', function (): void {
    ['lead' => $lead, 'analyst' => $ann] = restrictedScene();
    restrictTo($lead, ['ann', 'bob']);

    $lead->put(EV.'/restriction', ['named_members' => []])->assertUnprocessable();
    $lead->put(EV.'/restriction', ['named_members' => ['nobody']])->assertUnprocessable();
    $ann->put(EV.'/restriction', ['named_members' => ['ann']])->assertForbidden();
    restrictTo($lead, ['bob']);

    $lead->get(EV)->assertJson(['named_members' => ['bob']]);
    $ann->get(EV.'/content')->assertForbidden();
});

it('lifts a restriction as a separate operation, and lifting twice changes nothing', function (): void {
    ['lead' => $lead, 'viewer' => $vic, 'analyst' => $ann] = restrictedScene();
    restrictTo($lead, ['ann']);

    $ann->delete(EV.'/restriction')->assertForbidden();
    $lead->delete(EV.'/restriction')->assertOk()->assertJson(['restricted' => false]);
    $lead->delete(EV.'/restriction')->assertOk();

    expect($vic->get(EV.'/content')->streamedContent())->toBe(LOG)
        ->and(custodyOf($vic))->toBe(['collected', 'restriction_changed', 'restriction_changed', 'accessed']);
});

it('shows restriction_changed entries to every member without the names, and the rest only to the named', function (): void {
    ['lead' => $lead, 'analyst' => $ann, 'viewer' => $vic] = restrictedScene();
    restrictTo($lead, ['ann']);
    $ann->get(EV.'/content');

    $stub = Api::rows($vic->get(EV.'/custody'));

    expect(array_column($stub, 'action'))->toBe(['collected', 'restriction_changed'])
        ->and(array_column($stub, 'number'))->toBe([1, 2])
        ->and(array_column($stub, 'detail'))->toBe(['', 'Restricted to named members.'])
        ->and(array_column($stub, 'by'))->toBe(['', 'lead'])
        ->and(json_encode($stub))->not->toContain('fw-edge-02')->and(json_encode($stub))->not->toContain('vpn.log')
        ->and(custodyOf($ann))->toBe(['collected', 'restriction_changed', 'accessed']);
});

it('records when a Lead who was not named adds themselves, or lifts, in the custody chain everyone sees', function (): void {
    ['lead' => $lead, 'lee' => $lee, 'viewer' => $vic] = restrictedScene();
    restrictTo($lead, ['ann']);

    $lee->put(EV.'/restriction', ['named_members' => ['ann', 'lee']])->assertOk()->assertJson(['view' => 'full']);
    restrictTo($lead, ['ann']);
    $lead->delete(EV.'/restriction')->assertOk();

    $details = array_column(Api::rows($vic->get(EV.'/custody')), 'detail');
    expect($details)->toContain('A Lead who was not named added themselves.')
        ->and($details)->toContain('Restriction lifted by a Lead who was not named.');
});

it('soft-deletes a removed member named rows so re-adding them grants nothing back', function (): void {
    ['lead' => $lead, 'bob' => $bob] = restrictedScene();
    restrictTo($lead, ['ann', 'bob']);

    $lead->delete('/api/incidents/INC-0001/members/bob?version='.versionOf($lead, 'bob'))->assertNoContent();
    $lead->post('/api/incidents/INC-0001/members', ['username' => 'bob', 'role' => 'analyst'])->assertCreated();

    $bob->get(EV)->assertJson(['view' => 'restricted']);
    $lead->get(EV)->assertJson(['named_members' => ['ann']]);
});

it('refuses to remove the only named member with a 409 naming the items', function (): void {
    ['lead' => $lead] = restrictedScene();
    restrictTo($lead, ['ann']);
    $annVersion = versionOf($lead, 'ann');

    $lead->delete('/api/incidents/INC-0001/members/ann?version='.$annVersion)->assertConflict()
        ->assertJsonFragment(['message' => 'ann is the only member named on EV-001. Restrict it to someone else first.']);
    restrictTo($lead, ['bob']);
    $lead->delete('/api/incidents/INC-0001/members/ann?version='.$annVersion)->assertNoContent();
});

it('creates a redaction as new Evidence linked to the original, which needs access to the original', function (): void {
    ['lead' => $lead, 'analyst' => $ann, 'bob' => $bob, 'viewer' => $vic] = restrictedScene();
    restrictTo($lead, ['ann']);
    $redacted = fn (): array => [...evidenceMeta(), 'title' => 'Redacted log', 'file' => UploadedFile::fake()->createWithContent('r.log', "line1\n[removed]\n")];

    $bob->postFile(EV.'/redactions', $redacted())->assertForbidden();
    $vic->postFile(EV.'/redactions', $redacted())->assertForbidden();
    $ann->postFile(EV.'/redactions', ['file' => UploadedFile::fake()->createWithContent('r.log', LOG)] + $redacted())->assertUnprocessable();
    $ann->postFile(EV.'/redactions', $redacted())->assertCreated()
        ->assertJson(['code' => 'EV-002', 'redacted_from' => 'EV-001', 'restricted' => false]);

    $ann->get(EV)->assertJson(['redacted_copies' => ['EV-002']]);
    expect(custodyOf($ann))->toBe(['collected', 'restriction_changed', 'redaction_created'])
        ->and($ann->get(EV.'/content')->streamedContent())->toBe(LOG);
});

it('needs access to the content to supersede an item', function (): void {
    ['lead' => $lead, 'analyst' => $ann, 'bob' => $bob] = restrictedScene();
    restrictTo($lead, ['ann']);
    $upload = fn (): array => [...evidenceMeta(), 'supersedes' => 'EV-001', 'file' => UploadedFile::fake()->createWithContent('v2.log', 'v2')];

    $bob->postFile('/api/incidents/INC-0001/evidence', $upload())->assertForbidden();
    $ann->postFile('/api/incidents/INC-0001/evidence', $upload())->assertCreated();
});

it('names the uploader and collector when evidence is uploaded restricted', function (): void {
    ['analyst' => $ann, 'bob' => $bob] = restrictedScene();

    $ann->postFile('/api/incidents/INC-0001/evidence', [...evidenceMeta(), 'restricted_to' => ['bob'], 'file' => UploadedFile::fake()->createWithContent('m.raw', 'mem')])
        ->assertCreated()->assertJson(['restricted' => true, 'named_members' => ['ann', 'bob']]);
    $bob->get('/api/incidents/INC-0001/evidence/EV-002/content')->assertOk();
});

it('strips redaction_created details from the custody view of members who are not named', function (): void {
    ['lead' => $lead, 'analyst' => $ann, 'viewer' => $vic] = restrictedScene();
    restrictTo($lead, ['ann']);
    $ann->postFile(EV.'/redactions', [...evidenceMeta(), 'file' => UploadedFile::fake()->createWithContent('r.log', 'x')])->assertCreated();

    $stub = Api::rows($vic->get(EV.'/custody'));

    expect(array_column($stub, 'action'))->toBe(['collected', 'restriction_changed', 'redaction_created'])
        ->and(array_column($stub, 'detail'))->toBe(['', 'Restricted to named members.', '']);
});

it('keeps the names and restricted titles out of the audit log for members who may not see them', function (): void {
    ['lead' => $lead, 'viewer' => $vic, 'analyst' => $ann] = restrictedScene();
    restrictTo($lead, ['ann']);

    $log = json_encode(Api::rows($vic->get('/api/incidents/INC-0001/audit')));
    $annLog = json_encode(Api::rows($ann->get('/api/incidents/INC-0001/audit')));
    $leadLog = json_encode(Api::rows($lead->get('/api/incidents/INC-0001/audit')));

    expect($log)->not->toContain('VPN authentication log')->and($log)->not->toContain('evidence_named_members')->and($log)->not->toContain('collected_by')
        ->and($annLog)->toContain('VPN authentication log')->and($annLog)->not->toContain('evidence_named_members')
        ->and($leadLog)->toContain('evidence_named_members');
});
