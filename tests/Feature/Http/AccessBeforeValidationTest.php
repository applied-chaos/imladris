<?php

declare(strict_types=1);

use App\Models\Principal;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Api;
use Tests\Support\ObservationScene;

const INC = '/api/incidents/INC-0001';

/**
 * @param  array<string, mixed>  $body
 * @return TestResponse<Response>
 */
function send(Api $as, string $verb, string $path, array $body): TestResponse
{
    return match ($verb) {
        'get' => $as->get($path),
        'delete' => $as->delete($path),
        'post' => $as->post($path, $body),
        'put' => $as->put($path, $body),
        default => $as->patch($path, $body),
    };
}

/** Routes that validate input. Each row: verb, path, a body or query that fails validation, and whether a Viewer may reach it. */
dataset('validated routes', [
    'create event' => ['post', INC.'/events', [], false],
    'change event' => ['patch', INC.'/events/EVT-001', [], false],
    'delete event (shared version rule)' => ['delete', INC.'/events/EVT-001', [], false],
    'graph (query)' => ['get', INC.'/graph', [], true],
    'search (query)' => ['get', INC.'/search?q[]=x', [], true],
    'observation list (query)' => ['get', INC.'/observations?kind=bogus', [], true],
    'timeline (query)' => ['get', INC.'/timeline?columns=x', [], true],
    'create observation' => ['post', INC.'/observations', [], false],
    'create finding' => ['post', INC.'/findings', [], false],
    'create relationship' => ['post', INC.'/relationships', [], false],
    'markings on a record' => ['put', INC.'/records/OB-001/markings', [], false],
    'add member' => ['post', INC.'/members', [], false],
    'change status' => ['post', INC.'/status', [], false],
    'change incident' => ['patch', INC, ['title' => ''], false],
    'start upload' => ['post', INC.'/evidence/uploads', [], false],
    'bulk accept' => ['post', INC.'/review/accept', [], false],
    'issue agent token' => ['post', INC.'/agent-tokens', [], false],
    'saved filter' => ['post', INC.'/timeline/filters', [], false],
]);

it('answers an outsider 404 and a Viewer 403 before validating, and still 422s a member', function (string $verb, string $path, array $body, bool $viewerMayRead): void {
    /** @var array<string, mixed> $body */
    $s = ObservationScene::make();

    send($s->outsider, $verb, $path, $body)->assertNotFound();
    if (! $viewerMayRead) {
        send($s->viewer, $verb, $path, $body)->assertForbidden();
    }
    send($s->lead, $verb, $path, $body)->assertUnprocessable();
})->with('validated routes');

it('answers a non-Admin 403 before validating Admin-only bodies, and still 422s an Admin', function (string $verb, string $path): void {
    $admin = Api::as(Principal::factory()->admin()->create());
    $person = Api::as(Principal::factory()->create());

    send($person, $verb, $path, [])->assertForbidden();
    send($admin, $verb, $path, [])->assertUnprocessable();
})->with([
    'settings' => ['patch', '/api/settings'],
    'default retention' => ['put', '/api/admin/retention/default'],
]);

it('answers someone who cannot edit Reference Data 403 before validating', function (): void {
    $person = Api::as(Principal::factory()->create());

    $person->post('/api/reference-data', [])->assertForbidden();
});
