<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Models\Principal;
use Tests\Support\Api;

/**
 * @return array{analyst: Api, viewer: Api}
 */
function evidenceWith(string $body, string $name = 'vpn.log'): array
{
    $scene = evidenceScene();
    $scene['analyst']->postFile('/api/incidents/INC-0001/evidence', [
        ...evidenceMeta(), 'file' => UploadedFile::fake()->createWithContent($name, $body),
    ])->assertCreated();

    return $scene;
}

function evidenceScene2(): Api
{
    return Api::as(Principal::query()->where('username', 'ann')->firstOrFail());
}

/** @return list<string> */
function custodyActions(Api $api): array
{
    return array_column(Api::rows($api->get('/api/incidents/INC-0001/evidence/EV-001/custody')), 'action');
}

it('streams the original bytes to any member and records each access', function (): void {
    ['viewer' => $viewer] = evidenceWith(LOG);

    $response = $viewer->get('/api/incidents/INC-0001/evidence/EV-001/content')->assertOk();

    expect($response->streamedContent())->toBe(LOG)
        ->and($response->headers->get('content-disposition'))->toContain('EV-001-vpn.log')
        ->and($response->headers->get('x-content-type-options'))->toBe('nosniff')
        ->and(custodyActions($viewer))->toBe(['collected', 'accessed']);
});

it('previews a window of text lines and refuses binary content', function (): void {
    ['viewer' => $viewer] = evidenceWith(LOG);

    $viewer->get('/api/incidents/INC-0001/evidence/EV-001/preview?start=2&count=1')->assertOk()
        ->assertExactJson(['filename' => 'vpn.log', 'start' => 2, 'lines' => ['line2'], 'total_lines' => 3]);
    expect(custodyActions($viewer))->toBe(['collected', 'accessed']);

    $analyst = evidenceScene2();
    $analyst->postFile('/api/incidents/INC-0001/evidence', [
        ...evidenceMeta(), 'file' => UploadedFile::fake()->createWithContent('a.bin', "PK\x00\x01binary"),
    ])->assertCreated();
    $analyst->get('/api/incidents/INC-0001/evidence/EV-002/preview')->assertStatus(415);
});

it('re-hashes the stored bytes on verify and records whether they still match', function (): void {
    ['viewer' => $viewer] = evidenceWith(LOG);

    $viewer->post('/api/incidents/INC-0001/evidence/EV-001/verify')->assertOk()
        ->assertJson(['status' => 'complete', 'sha256' => hash('sha256', LOG), 'matches' => true]);

    $key = Storage::disk('evidence')->allFiles()[0];
    Storage::disk('evidence')->put($key, 'tampered');
    $viewer->post('/api/incidents/INC-0001/evidence/EV-001/verify')->assertOk()
        ->assertJson(['status' => 'complete', 'matches' => false]);

    $custody = Api::rows($viewer->get('/api/incidents/INC-0001/evidence/EV-001/custody'));
    expect(array_column($custody, 'action'))->toBe(['collected', 'verified', 'verified'])
        ->and(array_column($custody, 'hash_verified'))->toBe([true, true, false]);
});

it('records transfers and exports by hand, checking the copy hash when given', function (): void {
    ['analyst' => $analyst, 'viewer' => $viewer] = evidenceWith(LOG);
    $url = '/api/incidents/INC-0001/evidence/EV-001/custody';

    $viewer->post($url, ['action' => 'transferred', 'detail' => 'To counsel'])->assertForbidden();
    $analyst->post($url, ['action' => 'accessed', 'detail' => 'x'])->assertUnprocessable();
    $analyst->post($url, ['action' => 'exported', 'detail' => 'To insurer', 'sha256' => str_repeat('b', 64)])->assertUnprocessable();

    $rows = Api::rows($analyst->post($url, ['action' => 'transferred', 'detail' => 'To counsel', 'sha256' => hash('sha256', LOG)])->assertCreated());
    expect(array_column($rows, 'action'))->toBe(['collected', 'transferred'])
        ->and($rows[1])->toMatchArray(['by' => 'ann', 'detail' => 'To counsel', 'hash_verified' => true]);
});

it('keeps Evidence and its custody immutable in PostgreSQL itself', function (): void {
    evidenceWith(LOG);

    expect(fn () => DB::transaction(fn () => DB::table('evidence')->update(['title' => 'x'])))->toThrow(QueryException::class, 'immutable')
        ->and(fn () => DB::transaction(fn () => DB::table('evidence')->delete()))->toThrow(QueryException::class, 'immutable')
        ->and(fn () => DB::transaction(fn () => DB::table('custody_entries')->update(['detail' => 'x'])))->toThrow(QueryException::class, 'append-only')
        ->and(fn () => DB::transaction(fn () => DB::table('custody_entries')->delete()))->toThrow(QueryException::class, 'append-only');
});
