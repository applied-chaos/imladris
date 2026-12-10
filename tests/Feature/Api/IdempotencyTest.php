<?php

declare(strict_types=1);

use App\Auth\Allowlist\AllowlistEntry;
use App\Http\Api\IdempotencyKey;
use App\Models\Principal;
use Illuminate\Support\Facades\DB;
use Tests\Support\Api;

const ADD = '/api/v1/settings/allowlist';

it('returns the stored response for the same key and body, without running the write again', function (): void {
    $api = Api::as(Principal::factory()->admin()->create())->idempotent('run-1');
    $body = ['kind' => 'username', 'value' => 'alice'];

    $first = $api->post(ADD, $body)->assertCreated();
    $second = $api->post(ADD, $body)->assertCreated()->assertHeader('Idempotent-Replayed', 'true');

    expect($second->json())->toBe($first->json())
        ->and(AllowlistEntry::query()->where('value', 'alice')->count())->toBe(1)
        ->and($first->headers->has('Idempotent-Replayed'))->toBeFalse();
});

it('answers the same key with a different body 409 idempotency.conflict', function (): void {
    $api = Api::as(Principal::factory()->admin()->create())->idempotent('run-1');
    $api->post(ADD, ['kind' => 'username', 'value' => 'alice'])->assertCreated();

    $api->post(ADD, ['kind' => 'username', 'value' => 'bob'])->assertConflict()->assertJsonPath('code', 'idempotency.conflict');
    expect(AllowlistEntry::query()->where('value', 'bob')->exists())->toBeFalse();
});

it('scopes keys to the Principal', function (): void {
    $one = Api::as(Principal::factory()->admin()->create())->idempotent('shared');
    $two = Api::as(Principal::factory()->admin()->create())->idempotent('shared');

    $one->post(ADD, ['kind' => 'username', 'value' => 'alice'])->assertCreated();
    $two->post(ADD, ['kind' => 'username', 'value' => 'bob'])->assertCreated();
});

it('stores only a completed success, so a refused request runs again on retry', function (): void {
    $api = Api::as(Principal::factory()->admin()->create())->idempotent('bad');
    $api->post(ADD, ['kind' => 'email', 'value' => 'nope'])->assertUnprocessable();
    $api->post(ADD, ['kind' => 'email', 'value' => 'nope'])->assertUnprocessable()->assertHeaderMissing('Idempotent-Replayed');

    expect(IdempotencyKey::query()->where('key', 'bad')->exists())->toBeFalse();
});

it('answers a repeat while the first request is unfinished 409 idempotency.in_progress', function (): void {
    $admin = Principal::factory()->admin()->create();
    $api = Api::as($admin)->idempotent('slow');
    $api->post(ADD, ['kind' => 'username', 'value' => 'alice'])->assertCreated();
    IdempotencyKey::query()->where('key', 'slow')->update(['status' => null, 'response_body' => null]);

    $api->post(ADD, ['kind' => 'username', 'value' => 'alice'])->assertConflict()->assertJsonPath('code', 'idempotency.in_progress');
});

it('lets a retry take over a reservation left unfinished for over a minute, as after a crash', function (): void {
    $admin = Principal::factory()->admin()->create();
    $api = Api::as($admin)->idempotent('crashed');
    $api->post(ADD, ['kind' => 'username', 'value' => 'alice'])->assertCreated();
    IdempotencyKey::query()->where('key', 'crashed')->update(['status' => null, 'response_body' => null, 'created_at' => now()->subSeconds(61)]);
    DB::table('allowlist_entries')->delete();

    $api->post(ADD, ['kind' => 'username', 'value' => 'alice'])->assertCreated()->assertHeaderMissing('Idempotent-Replayed');
    expect(IdempotencyKey::query()->where('key', 'crashed')->value('status'))->toBe(201);
});

it('needs no key unless the route asks for one, and ignores reads', function (): void {
    $api = Api::as(Principal::factory()->admin()->create());
    $api->post(ADD, ['kind' => 'username', 'value' => 'alice'])->assertCreated();
    $api->idempotent('read')->get(ADD)->assertOk();

    expect(IdempotencyKey::query()->count())->toBe(0);
});

it('rejects an over-long key', function (): void {
    Api::as(Principal::factory()->admin()->create())->idempotent(str_repeat('k', 256))
        ->post(ADD, ['kind' => 'username', 'value' => 'alice'])->assertUnprocessable()->assertJsonPath('code', 'idempotency.invalid');
});

it('prunes keys after seven days', function (): void {
    $api = Api::as(Principal::factory()->admin()->create())->idempotent('old');
    $api->post(ADD, ['kind' => 'username', 'value' => 'alice'])->assertCreated();
    IdempotencyKey::query()->update(['created_at' => now()->subDays(8)]);

    (new IdempotencyKey)->pruneAll();

    expect(IdempotencyKey::query()->count())->toBe(0);
});
