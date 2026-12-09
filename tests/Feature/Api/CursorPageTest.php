<?php

declare(strict_types=1);

use App\Http\Api\CursorPage;
use App\Models\Principal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\Support\Api;

beforeEach(function (): void {
    Route::middleware('principal')->get('/api/v1/_probe/principals', fn (Request $request) => CursorPage::of(
        Principal::query()->orderBy('username')->orderBy('id'),
        $request,
        static fn (Principal $p): string => $p->username,
    ));
});

it('pages through every row exactly once', function (): void {
    foreach (range(1, 5) as $n) {
        Principal::factory()->create(['username' => "p{$n}"]);
    }
    $api = Api::as(Principal::factory()->create(['username' => 'zz']));

    $seen = [];
    $cursor = null;
    do {
        $page = $api->get('/api/v1/_probe/principals?limit=2'.($cursor === null ? '' : '&cursor='.urlencode($cursor)))->assertOk();
        $rows = $page->json('data');
        assert(is_array($rows));
        $seen = [...$seen, ...$rows];
        $next = $page->json('next_cursor');
        $cursor = is_string($next) ? $next : null;
    } while ($cursor !== null);

    expect($seen)->toBe(['p1', 'p2', 'p3', 'p4', 'p5', 'zz']);
});

it('answers a bad cursor or limit 422', function (): void {
    $api = Api::as(Principal::factory()->create());
    $api->get('/api/v1/_probe/principals?cursor=garbage')->assertUnprocessable()->assertJsonPath('code', 'cursor.invalid');
    $api->get('/api/v1/_probe/principals?limit=0')->assertUnprocessable()->assertJsonPath('code', 'validation.failed');
    $api->get('/api/v1/_probe/principals?limit=201')->assertUnprocessable();
});

it('ends with a null cursor when everything fits', function (): void {
    Api::as(Principal::factory()->create(['username' => 'only']))->get('/api/v1/_probe/principals')
        ->assertOk()->assertExactJson(['data' => ['only'], 'next_cursor' => null]);
});
