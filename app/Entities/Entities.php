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
     */
    public function revise(Entity $entity, EntityPayload $payload, string $basedOn, RevisionContext $context): Entity
    {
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

    /** The Entity a reference to `$entity` means today. A no-op until merges exist; #133 follows `merged_into` here, one hop. */
    public function canonical(Entity $entity): Entity
    {
        return $entity;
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
