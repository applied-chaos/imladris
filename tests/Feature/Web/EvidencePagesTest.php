<?php

declare(strict_types=1);

use App\Models\Principal;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Api;
use Tests\Support\Web;

use function Pest\Laravel\get;

/** @return array{lead: Principal, analyst: Principal, viewer: Principal, outsider: Principal} */
function evidencePagesScene(): array
{
    config(['evidence.disk' => 'evidence', 'broadcasting.default' => 'null']);
    Storage::fake('evidence');
    $people = [];
    foreach (['lead', 'analyst', 'viewer', 'outsider'] as $name) {
        $people[$name] = Principal::factory()->create(['username' => $name]);
    }
    Api::as($people['lead'])->post('/api/incidents', ['title' => 'Finance intrusion', 'members' => [
        ['username' => 'analyst', 'role' => 'analyst'],
        ['username' => 'viewer', 'role' => 'viewer'],
    ]])->assertCreated();

    return $people;
}

function evidencePagesItem(Principal $by, string $title = 'VPN log'): string
{
    $code = Api::as($by)->postFile('/api/incidents/INC-0001/evidence', [
        'title' => $title, 'type' => 'log_extract', 'source_system' => 'fw-edge-02',
        'collection_method' => 'Exported', 'collected_at' => '2026-11-29T01:12:00Z',
        'file' => UploadedFile::fake()->createWithContent('vpn.log', "a\nb\n"),
    ])->assertCreated()->json('code');
    assert(is_string($code));

    return $code;
}

it('sends guests to login and hides Evidence pages from non-members', function (): void {
    ['outsider' => $outsider, 'lead' => $lead] = evidencePagesScene();
    $code = evidencePagesItem($lead);

    get('/incidents/INC-0001/evidence')->assertRedirect('/login');
    foreach (['', '/new', "/{$code}"] as $suffix) {
        Web::as($outsider)->get("/incidents/INC-0001/evidence{$suffix}")->assertNotFound();
    }
});

it('lists Evidence for a Viewer and refuses the Add Evidence page below Analyst', function (): void {
    ['lead' => $lead, 'viewer' => $viewer, 'analyst' => $analyst] = evidencePagesScene();
    evidencePagesItem($lead);

    Web::as($viewer)->get('/incidents/INC-0001/evidence')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Evidence/Index')
        ->has('page.items', 1)
        ->where('page.items.0.code', 'EV-001')
        ->where('page.items.0.view', 'full')
        ->where('page.can_add', false));
    Web::as($viewer)->get('/incidents/INC-0001/evidence/new')->assertForbidden();
    Web::as($analyst)->get('/incidents/INC-0001/evidence/new')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Evidence/New')
        ->where('page.threshold_bytes', 67108864)
        ->where('page.may_loosen', false)
        ->has('page.members', 3));
    Web::as($lead)->get('/incidents/INC-0001/evidence/new')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('page.may_loosen', true));
});

it('shows the detail with its Chain of Custody and what the role may do', function (): void {
    ['lead' => $lead, 'viewer' => $viewer] = evidencePagesScene();
    $code = evidencePagesItem($lead);

    Web::as($viewer)->get("/incidents/INC-0001/evidence/{$code}")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Evidence/Show')
        ->where('page.evidence.view', 'full')
        ->where('page.custody.0.action', 'collected')
        ->where('page.can_write', false)->where('page.can_manage', false)->where('page.members', []));
    Web::as($lead)->get("/incidents/INC-0001/evidence/{$code}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('page.can_write', true)->where('page.can_manage', true)->has('page.members', 3));
    Web::as($lead)->get('/incidents/INC-0001/evidence/EV-099')->assertNotFound();
});

it('gives a member who is not named only the hash-only view and the reduced custody', function (): void {
    ['lead' => $lead, 'analyst' => $analyst] = evidencePagesScene();
    $code = evidencePagesItem($lead);
    Api::as($lead)->put("/api/incidents/INC-0001/evidence/{$code}/restriction", ['named_members' => ['lead']])->assertOk();

    Web::as($analyst)->get('/incidents/INC-0001/evidence')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('page.items.0.view', 'restricted')->missing('page.items.0.title'));
    Web::as($analyst)->get("/incidents/INC-0001/evidence/{$code}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('page.evidence.view', 'restricted')
        ->where('page.evidence.leads', ['lead'])
        ->where('page.evidence.named_members', [])
        ->where('page.custody.0.number', 1)
        ->where('page.custody.0.by', '')
        ->where('page.custody.1.action', 'restriction_changed'));
    Web::as($lead)->get("/incidents/INC-0001/evidence/{$code}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('page.evidence.view', 'full')->where('page.evidence.named_members', ['lead']));
});

it('makes the Incident read-only for writers once it is closed', function (): void {
    ['lead' => $lead] = evidencePagesScene();
    $code = evidencePagesItem($lead);
    Api::as($lead)->post('/api/incidents/INC-0001/status', ['status' => 'closed', 'version' => 1])->assertOk();

    Web::as($lead)->get("/incidents/INC-0001/evidence/{$code}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('page.can_write', false)->where('page.can_manage', false));
    Web::as($lead)->get('/incidents/INC-0001/evidence')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('page.can_add', false));
});
