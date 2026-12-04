<?php

declare(strict_types=1);

use App\Incidents\AuditEntryRecorded;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Records\AuditEntry;
use Illuminate\Broadcasting\BroadcastEvent;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Queue;
use Tests\Support\Api;
use Tests\Support\BrowserSession;
use Tests\Support\FakeIdentityProvider;

use function Pest\Laravel\postJson;

/** @return array{lead: Api, incident: Incident} */
function liveScene(): array
{
    $lead = Api::as(Principal::factory()->create(['username' => 'lead']));
    $lead->post('/api/incidents', ['title' => 'Finance intrusion'])->assertCreated();

    return ['lead' => $lead, 'incident' => Incident::query()->where('code', 'INC-0001')->firstOrFail()];
}

/** @return list<AuditEntryRecorded> */
function broadcastEvents(): array
{
    $events = [];
    Queue::assertPushed(BroadcastEvent::class, function (BroadcastEvent $job) use (&$events): bool {
        assert($job->event instanceof AuditEntryRecorded);
        $events[] = $job->event;

        return true;
    });

    return $events;
}

/** @return list<int> */
function incidentSequences(Incident $incident): array
{
    return array_values(AuditEntry::query()->where('incident_id', $incident->id)->orderBy('sequence')->get()
        ->map(static fn (AuditEntry $entry): int => $entry->sequence)->all());
}

it('queues one content-free broadcast per audit entry on the Incident channel, through the queue Horizon watches', function (): void {
    Queue::fake();
    ['lead' => $lead, 'incident' => $incident] = liveScene();
    $lead->patch('/api/incidents/INC-0001', ['version' => 1, 'title' => 'Finance breach'])->assertOk();

    $sequences = incidentSequences($incident);
    expect($sequences)->toHaveCount(3);

    Queue::assertPushedOn('broadcasts', BroadcastEvent::class);
    Queue::assertPushed(BroadcastEvent::class, 3);
    $sent = collect(broadcastEvents())->sortBy('sequence')->values()->all();
    $updated = $sent[2] ?? throw new LogicException('Expected three broadcasts');
    expect($updated->broadcastOn())->toEqual([new PrivateChannel('incident.INC-0001')])
        ->and($updated->broadcastWith())->toBe([
            'record_type' => 'incidents',
            'code' => 'INC-0001',
            'action' => 'updated',
            'sequence' => $sequences[2],
        ])
        ->and(array_map(fn (AuditEntryRecorded $e): int => $e->sequence, $sent))->toBe($sequences);
});

it('broadcasts nothing for a rolled-back change', function (): void {
    Queue::fake();
    ['lead' => $lead] = liveScene();
    Queue::assertPushed(BroadcastEvent::class, 2);

    $lead->patch('/api/incidents/INC-0001', ['version' => 9, 'title' => 'x'])->assertStatus(409);
    Queue::assertPushed(BroadcastEvent::class, 2);
});

it('authorises the channel for members of that Incident by session, and nobody else', function (): void {
    ['lead' => $lead] = liveScene();
    $auth = ['socket_id' => '123.456', 'channel_name' => 'private-incident.INC-0001'];

    FakeIdentityProvider::install('ann', subject: 'sub-ann');
    $ann = BrowserSession::login();
    $lead->post('/api/incidents/INC-0001/members', ['username' => 'ann', 'role' => 'viewer'])->assertCreated();

    $ann->post('/broadcasting/auth', $auth)->assertOk()->assertJsonStructure(['auth']);
    $ann->post('/broadcasting/auth', [...$auth, 'channel_name' => 'private-incident.INC-0002'])->assertForbidden();
    $ann->post('/broadcasting/auth', [...$auth, 'channel_name' => 'private-incident.INC-0001/..'])->assertForbidden();
});

it('refuses the channel to a signed-in non-member', function (): void {
    liveScene();
    FakeIdentityProvider::install('bob', subject: 'sub-bob');

    BrowserSession::login()
        ->post('/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => 'private-incident.INC-0001'])
        ->assertForbidden();
});

it('refuses channel authorisation without a session', function (): void {
    liveScene();
    $auth = ['socket_id' => '123.456', 'channel_name' => 'private-incident.INC-0001'];

    Auth::forgetGuards();
    postJson('/broadcasting/auth', $auth)->assertUnauthorized();
});

it('lets a reconnecting client fetch entries after its last sequence, oldest first', function (): void {
    ['lead' => $lead, 'incident' => $incident] = liveScene();
    $lead->patch('/api/incidents/INC-0001', ['version' => 1, 'title' => 'Finance breach'])->assertOk();
    $lead->patch('/api/incidents/INC-0001', ['version' => 2, 'title' => 'Finance breach 2'])->assertOk();
    $sequences = incidentSequences($incident);

    $missed = Api::rows($lead->get('/api/incidents/INC-0001/audit?after='.$sequences[1])->assertOk());
    expect(array_column($missed, 'sequence'))->toBe([$sequences[2], $sequences[3]]);

    expect(Api::rows($lead->get('/api/incidents/INC-0001/audit?after='.$sequences[3])->assertOk()))->toBe([]);
    $lead->get('/api/incidents/INC-0001/audit?after=-1')->assertUnprocessable();
});
