<?php

declare(strict_types=1);

use App\Entities\Entities;
use App\Entities\Entity;
use App\Entities\EntityKind;
use App\Entities\EntityPayload;
use App\Entities\EntityRevision;
use App\Entities\IdentifierNamespace;
use App\Revisions\RevisionContext;
use App\Revisions\Revisions;
use App\Revisions\StaleRevision;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Tests\Support\Estate;

use function Pest\Laravel\travel;

function payloadNamed(string $name, string $host = 'web-03'): EntityPayload
{
    return new EntityPayload(EntityKind::Server, $name, null, [Estate::identifier(IdentifierNamespace::Hostname, $host)]);
}

it('creates a head at Revision 1 and appends numbered Revisions the head points at', function (): void {
    $author = Estate::person();
    $context = new RevisionContext($author, null, 'first');
    $entity = app(Revisions::class)->create(Entity::class, payloadNamed('WEB-03'), $context);
    $first = $entity->current_revision_id;

    $revised = app(Revisions::class)->append($entity, payloadNamed('WEB-03 renamed'), (string) $first, new RevisionContext($author, null, 'rename'));

    expect($entity->reference)->toStartWith('ENT-')
        ->and($revised->current?->number)->toBe(2)
        ->and($revised->current_revision_id)->not->toBe($first)
        ->and($revised->revisions()->pluck('number')->all())->toBe([1, 2])
        ->and($revised->revisions()->pluck('reason')->all())->toBe(['first', 'rename']);
});

it('refuses a stale base Revision and says what is current', function (): void {
    $author = Estate::person();
    $context = new RevisionContext($author, null, null);
    $entity = app(Revisions::class)->create(Entity::class, payloadNamed('WEB-03'), $context);
    $first = (string) $entity->current_revision_id;
    app(Revisions::class)->append($entity, payloadNamed('WEB-03b'), $first, $context);

    $stale = null;
    try {
        app(Revisions::class)->append($entity, payloadNamed('WEB-03c'), $first, $context);
    } catch (StaleRevision $e) {
        $stale = $e;
    }
    assert($stale instanceof StaleRevision);
    expect($stale->current->current_revision_id)->not->toBe($first);
    expect(EntityRevision::query()->where('record_id', $entity->id)->count())->toBe(2);
});

it('refuses to update, delete or truncate a Revision row, in the model and in the database', function (): void {
    $entity = Estate::register('WEB-03', Estate::identifier(IdentifierNamespace::Hostname, 'web-03'));
    $revision = EntityRevision::query()->where('record_id', $entity->id)->firstOrFail();

    expect(fn () => $revision->update(['reason' => 'edited']))->toThrow(LogicException::class)
        ->and(fn () => $revision->delete())->toThrow(LogicException::class);

    foreach (['update entity_revisions set reason = \'x\'', 'delete from entity_revisions', 'truncate entity_revisions cascade'] as $sql) {
        expect(fn () => DB::transaction(fn () => DB::unprepared($sql)))->toThrow(QueryException::class, 'append-only');
    }
    expect(EntityRevision::query()->count())->toBe(1);
});

it('refuses a head that points at another record\'s Revision', function (): void {
    $a = Estate::register('A', Estate::identifier(IdentifierNamespace::Hostname, 'a'));
    $b = Estate::register('B', Estate::identifier(IdentifierNamespace::Hostname, 'b'));

    expect(fn () => DB::transaction(fn () => DB::table('entities')->where('id', $a->id)->update(['current_revision_id' => $b->current_revision_id])))
        ->toThrow(QueryException::class);
});

it('answers as-of T with the latest Revision recorded at or before T', function (): void {
    Date::setTestNow('2026-12-10 09:00:00');
    $author = Estate::person();
    $entity = app(Revisions::class)->create(Entity::class, payloadNamed('first'), new RevisionContext($author, null, null));
    travel(2)->hours();
    app(Revisions::class)->append($entity, payloadNamed('second'), (string) $entity->current_revision_id, new RevisionContext($author, null, null));

    $nameAt = static fn (string $at): ?string => ($entity->revisionAsOf(Date::parse($at)) instanceof EntityRevision ? $entity->revisionAsOf(Date::parse($at))->typed()->name : null);

    expect($nameAt('2026-12-10 08:59:59'))->toBeNull()
        ->and($nameAt('2026-12-10 09:00:00'))->toBe('first')
        ->and($nameAt('2026-12-10 10:59:59'))->toBe('first')
        ->and($nameAt('2026-12-10 11:00:00'))->toBe('second')
        ->and(EntityRevision::query()->asOf(Date::parse('2026-12-10 10:00:00'))->count())->toBe(1);
});

it('keeps recorded_at monotonic even if the clock steps back', function (): void {
    Date::setTestNow('2026-12-10 09:00:00');
    $author = Estate::person();
    $entity = app(Revisions::class)->create(Entity::class, payloadNamed('first'), new RevisionContext($author, null, null));
    Date::setTestNow('2026-12-10 08:00:00');
    $revised = app(Revisions::class)->append($entity, payloadNamed('second'), (string) $entity->current_revision_id, new RevisionContext($author, null, null));

    expect($revised->revisionAsOf(Date::parse('2026-12-10 08:30:00')))->toBeNull()
        ->and($revised->current?->recorded_at->toIso8601String())->toBe(Date::parse('2026-12-10 09:00:00')->toIso8601String());
});

it('audits every Revision with who, which Run and why', function (): void {
    $author = Estate::person();
    $entity = app(Revisions::class)->create(Entity::class, payloadNamed('first'), new RevisionContext($author, null, 'registered'));
    app(Revisions::class)->append($entity, payloadNamed('second'), (string) $entity->current_revision_id, new RevisionContext($author, null, 'renamed'));

    $rows = DB::table('audit_log')->where('entity_type', 'entities')->where('entity_id', $entity->id)->orderBy('sequence')->get();

    expect($rows->pluck('action')->all())->toBe(['created', 'updated'])
        ->and($rows->pluck('author_id')->unique()->all())->toBe([$author->id])
        ->and($rows->last()?->after)->toContain('"reason": "renamed"');
});

it('keeps Entities::canonical a no-op until merges exist', function (): void {
    $entity = Estate::register('WEB-03', Estate::identifier(IdentifierNamespace::Hostname, 'web-03'));

    expect(app(Entities::class)->canonical($entity)->is($entity))->toBeTrue();
});
