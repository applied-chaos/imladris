<?php

declare(strict_types=1);

use App\Entities\Entities;
use App\Entities\EntityKind;
use App\Entities\EntityPayload;
use App\Entities\IdentifierNamespace;
use App\Incidents\Role;
use App\Models\Principal;
use App\Revisions\RevisionContext;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Estate;
use Tests\Support\Web;

it('lists Entities with filters and links by reference', function (): void {
    $person = Estate::person(Role::BlueTeamOperator);
    Estate::register('WEB-03', Estate::identifier(IdentifierNamespace::Hostname, 'web-03'), $person);
    Estate::register('Jane', Estate::identifier(IdentifierNamespace::Username, 'jdoe'), $person, EntityKind::Account);

    Web::as($person)->get('/entities')->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->component('Entities/Registry')->has('entities', 2)->where('entities.0.name', 'WEB-03')->where('next_cursor', null),
    );
    Web::as($person)->get('/entities?kind=account&q=jdoe')->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->has('entities', 1)->where('entities.0.name', 'Jane')->where('filters.kind', 'account')->where('filters.q', 'jdoe'),
    );
    Web::as($person)->get('/entities?kind=planet')->assertSessionHasErrors('kind');
});

it('shows an Entity with its current identifiers and every Revision, newest first', function (): void {
    $person = Estate::person();
    $entity = Estate::register('WEB-03', Estate::identifier(IdentifierNamespace::Ip, '10.0.0.5'), $person);
    app(Entities::class)->revise($entity, new EntityPayload(EntityKind::Server, 'WEB-03', null, [
        Estate::identifier(IdentifierNamespace::Ip, '10.0.0.5', null, '2026-09-30T00:00:00Z'),
        Estate::identifier(IdentifierNamespace::Ip, '10.0.0.9', '2026-09-30T00:00:00Z'),
    ]), (string) $entity->current_revision_id, new RevisionContext($person, null, 'Moved address'));

    Web::as($person)->get("/entities/{$entity->reference}")->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->component('Entities/Show')
            ->where('entity.reference', $entity->reference)->has('entity.identifiers', 2)
            ->has('revisions', 2)->where('revisions.0.number', 2)->where('revisions.0.reason', 'Moved address')->where('revisions.1.number', 1),
    );
});

it('keeps both pages to people holding entity.read on some Incident', function (): void {
    $entity = Estate::register('WEB-03', Estate::identifier(IdentifierNamespace::Hostname, 'web-03'));

    Web::as(Principal::factory()->create())->get('/entities')->assertForbidden();
    Web::as(Estate::person(Role::ReadOnlyStakeholder))->get("/entities/{$entity->id}")->assertForbidden();
    Web::as(Principal::factory()->admin()->create())->get('/entities')->assertForbidden();
});

it('shows which Entity a merged one now points at', function (): void {
    $person = Estate::person();
    $a = Estate::register('A', Estate::identifier(IdentifierNamespace::Hostname, 'a'), $person);
    $b = Estate::register('B', Estate::identifier(IdentifierNamespace::Hostname, 'b'), $person);
    app(Entities::class)->merge($b, $a, (string) $b->current_revision_id, new RevisionContext($person, null, 'Same machine'));

    Web::as($person)->get("/entities/{$b->reference}")->assertInertia(fn (AssertableInertia $page) => $page->component('Entities/Show')->where('entity.merged_into', $a->reference));
});
