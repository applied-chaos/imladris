<?php

declare(strict_types=1);

use Inertia\Testing\AssertableInertia;
use Tests\Support\ObservationScene;
use Tests\Support\TimelineScene;
use Tests\Support\Web;

use function Pest\Laravel\get;

const RECORD_PAGE = '/incidents/INC-0001/records';

it('sends guests to login and hides the page from non-members', function (): void {
    ObservationScene::make();

    get(RECORD_PAGE)->assertRedirect('/login');
    Web::as(Web::named('outsider'))->get(RECORD_PAGE)->assertNotFound();
});

it('lists records, filters by Tag and reports a bad filter', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'fs-01']);
    $s->record('host', ['name' => 'fs-02']);
    $s->analyst->post(TimelineScene::BASE."/observations/{$host}/tags", ['name' => 'key'])->assertOk();

    Web::as(Web::named('viewer'))->get(RECORD_PAGE)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Records/Index')
        ->where('list.total', 2)
        ->where('list.limit', 25)
        ->where('list.filter_error', null));
    Web::as(Web::named('viewer'))->get(RECORD_PAGE.'?filter=tag:key')->assertInertia(fn (AssertableInertia $page) => $page
        ->has('list.rows', 1)
        ->where('list.rows.0.code', $host)
        ->where('list.rows.0.tags.0.name', 'key'));
    Web::as(Web::named('viewer'))->get(RECORD_PAGE.'?filter=nope:1')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->has('list.rows', 0)
        ->where('list.total', 0)
        ->where('list.filter_error', fn (string $m): bool => $m !== ''));
});
