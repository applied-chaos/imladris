<?php

declare(strict_types=1);

use App\Incidents\Role;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Incidents;
use Tests\Support\SearchWorld;
use Tests\Support\Web;

use function Pest\Laravel\get;

it('renders the empty form without results until something is asked for', function (): void {
    $person = Incidents::holding(Role::Investigator, Incidents::create());

    Web::as($person)->get('/search')->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->component('Search/Index')->where('search.results', null)->where('search.query.q', ''),
    );
});

it('returns results for a query and echoes the form', function (): void {
    $f = SearchWorld::build();

    Web::as($f->owner)->get('/search?q=zebra&kind=assertion')->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->component('Search/Index')
            ->where('search.query.q', 'zebra')
            ->where('search.query.kind', 'assertion')
            ->has('search.results.data', 2)
            ->where('search.results.truncated', false),
    );
});

it('does not match a Restricted Observation by its words for a caller who may not read it', function (): void {
    $f = SearchWorld::build();
    $operator = Incidents::holding(Role::BlueTeamOperator, $f->a);

    Web::as($operator)->get('/search?q=quokka-svc')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('search.results.data', 0));
    Web::as($operator)->get('/search?q='.$f->restricted)->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->where('search.results.data.0.content_withheld', true)->where('search.results.data.0.title', null),
    );
});

it('sends a signed-out visitor to sign in', function (): void {
    get('/search')->assertRedirect('/login');
});
