<?php

declare(strict_types=1);

namespace App\Entities;

use App\Revisions\RevisionContext;
use App\Revisions\Revisions;
use App\Revisions\StaleRevision;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Entity registration, revision and resolution (ADR 0047). Stateless. Every read that follows Entities from another record
 * goes through `canonical()`, so a merge (#133) redirects them all in one place.
 */
final class Entities
{
    private const string EXCLUSION_VIOLATION = '23P01';

    public function __construct(private readonly Revisions $revisions) {}

    /** @throws IdentifierClash */
    public function register(EntityPayload $payload, RevisionContext $context): Entity
    {
        return $this->guarded($payload, null, fn (): Entity => $this->revisions->create(Entity::class, $payload, $context));
    }

    /**
     * Throws `StaleRevision` when `$basedOn` is no longer current.
     *
     * @throws IdentifierClash
     * @throws MergeRefused when the Entity has been merged into another
     */
    public function revise(Entity $entity, EntityPayload $payload, string $basedOn, RevisionContext $context): Entity
    {
        if ($entity->merged_into !== null) {
            throw new MergeRefused(MergeRefusal::Merged);
        }

        return $this->guarded($payload, $entity->id, fn (): Entity => $this->revisions->append($entity, $payload, $basedOn, $context));
    }

    /**
     * Registers the item unless its identifiers already name one Entity exactly (same name, same window): then that Entity is
     * the answer, so running an import twice adds nothing. A partial or overlapping match is a clash, never a merge.
     */
    public function import(EntityPayload $payload, RevisionContext $context): ImportOutcome
    {
        $matches = $this->clashes($payload, null);
        if ($matches === []) {
            try {
                return new ImportOutcome(ImportStatus::Created, $this->register($payload, $context));
            } catch (IdentifierClash $clash) {
                return new ImportOutcome(ImportStatus::Clash, null, $clash->matches);
            }
        }

        $entityIds = array_unique(array_map(static fn (IdentifierMatch $match): string => $match->entity->id, $matches));
        $allIdentical = count($entityIds) === 1 && $this->everyIdentifierMatchedExactly($payload, $matches);

        return $allIdentical
            ? new ImportOutcome(ImportStatus::Existing, $matches[0]->entity)
            : new ImportOutcome(ImportStatus::Clash, null, $matches);
    }

    /**
     * The registry listing, ordered by reference: optionally one kind, and a text that matches a name or an identifier value.
     *
     * @return Builder<Entity>
     */
    public function listing(?EntityKind $kind, ?string $text): Builder
    {
        $query = Entity::query()->select('entities.*')->with('current.author')
            ->join('entity_revisions as current_revision', 'current_revision.id', '=', 'entities.current_revision_id');
        if ($kind !== null) {
            $query->whereRaw("current_revision.payload->>'kind' = ?", [$kind->value]);
        }
        if ($text !== null && $text !== '') {
            $like = '%'.addcslashes($text, '\\%_').'%';
            $query->where(fn (Builder $q) => $q->whereRaw("current_revision.payload->>'name' ilike ?", [$like])
                ->orWhereExists(fn (QueryBuilder $e) => $e->selectRaw('1')->from('entity_identifiers')->whereColumn('entity_identifiers.entity_id', 'entities.id')->where('value', 'ilike', $like)));
        }

        return $query->orderBy('entities.reference_number');
    }

    /** The Entity holding `$value` in `$namespace` at `$at`, or null. Never creates one. */
    public function resolve(IdentifierNamespace $namespace, string $value, CarbonInterface $at): ?Entity
    {
        $id = DB::table('entity_identifiers')
            ->where('namespace', $namespace->value)->where('value', $value)
            ->where(fn (QueryBuilder $q) => $q->whereNull('valid_from')->orWhere('valid_from', '<=', $at))
            ->where(fn (QueryBuilder $q) => $q->whereNull('valid_to')->orWhere('valid_to', '>', $at))
            ->value('entity_id');
        if (! is_string($id)) {
            return null;
        }

        return $this->canonical(Entity::query()->findOrFail($id));
    }

    /** The Entity a reference to `$entity` means today: the one it was merged into, if any. One hop, because merging collapses chains. */
    public function canonical(Entity $entity): Entity
    {
        return $entity->merged_into === null ? $entity : Entity::query()->findOrFail($entity->merged_into);
    }

    /**
     * Merge `$source` (B) into `$into` (A): a Revision on B marks it merged, and any Entity already merged into B is pointed at A,
     * so a redirect is never more than one hop (ADR 0047). Merging B into the Entity it already points at changes nothing.
     * Throws `StaleRevision` when `$basedOn` is not B's current Revision.
     *
     * @throws MergeRefused
     */
    public function merge(Entity $source, Entity $into, string $basedOn, RevisionContext $context): Entity
    {
        if ($source->is($into)) {
            throw new MergeRefused(MergeRefusal::Itself);
        }

        return DB::transaction(function () use ($source, $into, $basedOn, $context): Entity {
            // Both heads are locked in id order, so two opposite merges queue instead of deadlocking.
            $locked = Entity::query()->whereIn('id', [$source->id, $into->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $source = $locked->get($source->id) ?? throw new MergeRefused(MergeRefusal::Merged);
            $into = $locked->get($into->id) ?? throw new MergeRefused(MergeRefusal::Merged);

            if ($source->merged_into === $into->id) {
                return $source;
            }
            if ($source->merged_into !== null) {
                throw new MergeRefused(MergeRefusal::AlreadyMerged);
            }
            if ($into->merged_into !== null) {
                throw new MergeRefused(MergeRefusal::TargetMerged);
            }

            $merged = $this->revisions->append($source, $this->payloadOf($source)->withMergedInto($into->id), $basedOn, $context);

            $earlier = Entity::query()->where('merged_into', $source->id)->orderBy('id')->lockForUpdate()->get();
            $repoint = new RevisionContext($context->author, $context->agentRunId, "Now redirected to {$into->reference}, because {$source->reference} was merged into it: {$context->reason}");
            foreach ($earlier as $entity) {
                $this->revisions->append($entity, $this->payloadOf($entity)->withMergedInto($into->id), (string) $entity->current_revision_id, $repoint);
            }

            return $merged;
        });
    }

    /**
     * Split `$source`: create a new Entity (`$kind`, `$name`, `$description`) holding the `$moved` identifiers, and record a
     * Revision on `$source` without them. Each moved identifier must match one `$source` holds (same name and window); the
     * identifier's source text is kept. `$source` must keep at least one identifier. Both writes commit together.
     *
     * @param  list<EntityIdentifier>  $moved
     * @return array{source: Entity, created: Entity}
     *
     * @throws MergeRefused
     * @throws StaleRevision
     * @throws ValidationException
     */
    public function split(Entity $source, EntityKind $kind, string $name, ?string $description, array $moved, string $basedOn, RevisionContext $context): array
    {
        return DB::transaction(function () use ($source, $kind, $name, $description, $moved, $basedOn, $context): array {
            $locked = Entity::query()->whereKey($source->id)->lockForUpdate()->firstOrFail();
            if ($locked->merged_into !== null) {
                throw new MergeRefused(MergeRefusal::Merged);
            }
            if ($locked->current_revision_id !== $basedOn) {
                throw new StaleRevision($locked);
            }

            $current = $this->payloadOf($locked);
            $remaining = $current->identifiers;
            $taken = [];
            $errors = [];
            foreach ($moved as $i => $wanted) {
                $index = array_find_key($remaining, static fn (EntityIdentifier $held): bool => $held->sameAs($wanted));
                if ($index === null) {
                    $errors["identifiers.{$i}.value"] = ['This Entity does not hold that identifier over that period.'];

                    continue;
                }
                $taken[] = $remaining[$index];
                unset($remaining[$index]);
            }
            if ($remaining === []) {
                $errors['identifiers'] = ['An Entity must keep at least one identifier; to move them all, merge instead.'];
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $revised = $this->revise($locked, $current->withIdentifiers(array_values($remaining)), $basedOn, $context);
            $created = $this->register(new EntityPayload($kind, $name, $description, $taken), $context);

            return ['source' => $revised, 'created' => $created];
        });
    }

    /**
     * Undo the merge of `$source` (ADR 0047: a wrong merge is undone by a split): it is live again, and every Entity whose redirect
     * was moved onto the survivor by that merge points at `$source` again. References stored as `$source` follow it back through
     * `canonical()`; ones recorded against the survivor while the redirect held cannot be told apart and stay.
     *
     * @return array{source: Entity, created: Entity} the survivor it was merged into, and `$source` restored
     *
     * @throws StaleRevision
     */
    public function unmerge(Entity $source, string $basedOn, RevisionContext $context): array
    {
        return DB::transaction(function () use ($source, $basedOn, $context): array {
            $locked = Entity::query()->whereKey($source->id)->lockForUpdate()->firstOrFail();
            $survivorId = $locked->merged_into ?? throw new MergeRefused(MergeRefusal::NotMerged);
            $restored = $this->revisions->append($locked, $this->payloadOf($locked)->withMergedInto(null), $basedOn, $context);

            $repoint = new RevisionContext($context->author, $context->agentRunId, "Redirected to {$locked->reference} again, because its merge was undone: {$context->reason}");
            foreach (Entity::query()->where('merged_into', $survivorId)->orderBy('id')->lockForUpdate()->get() as $entity) {
                $previous = EntityRevision::query()->where('record_id', $entity->id)->where('id', '<>', $entity->current_revision_id)->orderByDesc('number')->first();
                if ($previous?->typed()->mergedInto === $locked->id) {
                    $this->revisions->append($entity, $this->payloadOf($entity)->withMergedInto($locked->id), (string) $entity->current_revision_id, $repoint);
                }
            }

            return ['source' => Entity::query()->findOrFail($survivorId), 'created' => $restored];
        });
    }

    private function payloadOf(Entity $entity): EntityPayload
    {
        $current = $entity->current_revision_id === null ? null : EntityRevision::query()->find($entity->current_revision_id);
        assert($current instanceof EntityRevision);

        return $current->typed();
    }

    /**
     * Identifiers of `$payload` that another Entity already holds over an overlapping window.
     *
     * @return list<IdentifierMatch>
     */
    public function clashes(EntityPayload $payload, ?string $exceptEntityId): array
    {
        $matches = [];
        foreach ($payload->identifiers as $requested) {
            $rows = DB::table('entity_identifiers')
                ->where('namespace', $requested->namespace->value)->where('value', $requested->value)
                ->when($exceptEntityId !== null, fn (QueryBuilder $q) => $q->where('entity_id', '!=', $exceptEntityId))
                ->whereRaw("tstzrange(valid_from, valid_to, '[)') && tstzrange(?::timestamptz, ?::timestamptz, '[)')", [$requested->validFrom, $requested->validTo])
                ->orderBy('id')->get();
            foreach ($rows as $row) {
                $entityId = $row->entity_id;
                assert(is_string($entityId));
                $matches[] = new IdentifierMatch($requested, $this->identifierOf($row), Entity::query()->with('current.author')->findOrFail($entityId));
            }
        }

        return $matches;
    }

    /**
     * @param  Closure(): Entity  $write
     *
     * @throws IdentifierClash
     */
    private function guarded(EntityPayload $payload, ?string $exceptEntityId, Closure $write): Entity
    {
        $this->assertNoClash($payload, $exceptEntityId);
        try {
            return $write();
        } catch (QueryException $e) {
            // Two requests passed the check together; the exclusion constraint is the arbiter.
            if ($e->getCode() !== self::EXCLUSION_VIOLATION) {
                throw $e;
            }
            $this->assertNoClash($payload, $exceptEntityId);

            throw $e;
        }
    }

    private function assertNoClash(EntityPayload $payload, ?string $exceptEntityId): void
    {
        $matches = $this->clashes($payload, $exceptEntityId);
        if ($matches !== []) {
            throw new IdentifierClash($matches);
        }
    }

    /** @param list<IdentifierMatch> $matches */
    private function everyIdentifierMatchedExactly(EntityPayload $payload, array $matches): bool
    {
        foreach ($payload->identifiers as $requested) {
            $held = array_filter($matches, static fn (IdentifierMatch $m): bool => $m->requested === $requested);
            if ($held === [] || array_filter($held, static fn (IdentifierMatch $m): bool => ! $m->existing->sameAs($requested)) !== []) {
                return false;
            }
        }

        return true;
    }

    private function identifierOf(object $row): EntityIdentifier
    {
        /** @var array<string, mixed> $data */
        $data = (array) $row;
        $data['valid_from'] = is_string($data['valid_from']) ? $data['valid_from'] : null;
        $data['valid_to'] = is_string($data['valid_to']) ? $data['valid_to'] : null;

        return EntityIdentifier::fromArray($data);
    }
}
