<?php

declare(strict_types=1);

namespace App\Investigations;

use App\Data\InvestigationData;
use App\Data\InvestigationEntityData;
use App\Data\InvestigationRevisionData;
use App\Entities\Entity;
use App\Entities\EntityRevision;
use App\Models\Principal;
use App\Support\Scalar;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Turns Investigations into their API shapes with one query per kind of thing they point at, however many there are. Make one
 * per request; never keep it in a singleton.
 */
final class InvestigationPresenter
{
    private function __construct(private readonly Principal $viewer) {}

    public static function for(Principal $viewer): self
    {
        return new self($viewer);
    }

    public function viewer(): Principal
    {
        return $this->viewer;
    }

    /**
     * The Investigations at their current Revision.
     *
     * @param  iterable<Investigation>  $investigations
     * @return list<InvestigationData>
     */
    public function current(iterable $investigations): array
    {
        $investigations = [...$investigations];
        $ids = array_map(static fn (Investigation $i): string => $i->id, $investigations);
        $payloads = [];
        foreach ($investigations as $investigation) {
            $investigation->loadMissing(['current.author', 'incident']);
            $current = $investigation->current;
            assert($current instanceof InvestigationRevision);
            $payloads[$investigation->id] = $current->typed();
        }
        $entities = $this->entities(array_merge([], ...array_values(array_map(static fn (InvestigationPayload $p): array => $p->entities, $payloads))));
        $questions = DB::table('open_questions')->whereIn('investigation_id', $ids)->where('status', OpenQuestionStatus::Open->value)->whereNull('deleted_at')
            ->groupBy('investigation_id')->selectRaw('investigation_id, count(*) as total')->pluck('total', 'investigation_id');
        $links = DB::table('investigation_links')->whereIn('investigation_id', $ids)->groupBy('investigation_id', 'kind')
            ->selectRaw('investigation_id, kind, count(*) as total')->get();
        $linkCount = static fn (string $id, InvestigationLinkKind $kind): int => Scalar::int($links->where('investigation_id', $id)->where('kind', $kind->value)->sum('total'));

        return array_values(array_map(function (Investigation $investigation) use ($payloads, $entities, $questions, $linkCount): InvestigationData {
            $current = $investigation->current;
            assert($current instanceof InvestigationRevision);
            $payload = $payloads[$investigation->id];

            return new InvestigationData(
                $investigation->id,
                $investigation->reference,
                $investigation->incident_id,
                $investigation->incident->reference,
                $payload->question,
                $payload->status,
                $payload->status->next(),
                $this->scope($payload, $entities),
                $payload->windowFrom?->toIso8601String(),
                $payload->windowUntil?->toIso8601String(),
                $payload->conclusion,
                Scalar::int($questions->get($investigation->id, 0)),
                $linkCount($investigation->id, InvestigationLinkKind::AgentRun),
                $linkCount($investigation->id, InvestigationLinkKind::Assertion),
                $current->id,
                $current->number,
                $current->recorded_at->toIso8601String(),
                $current->author->username,
                $current->agent_run_id,
                $current->reason,
                $investigation->created_at->toIso8601String(),
            );
        }, $investigations));
    }

    /**
     * @param  iterable<InvestigationRevision>  $revisions
     * @return list<InvestigationRevisionData>
     */
    public function revisions(iterable $revisions): array
    {
        $revisions = [...$revisions];
        $payloads = array_map(static fn (InvestigationRevision $r): InvestigationPayload => $r->typed(), $revisions);
        $entities = $this->entities(array_merge([], ...array_map(static fn (InvestigationPayload $p): array => $p->entities, $payloads)));

        return array_map(static function (InvestigationRevision $revision, InvestigationPayload $p) use ($entities): InvestigationRevisionData {
            $revision->loadMissing('author');

            return new InvestigationRevisionData(
                $revision->id,
                $revision->number,
                $revision->recorded_at->toIso8601String(),
                $revision->author->username,
                $revision->agent_run_id,
                $revision->reason,
                $p->question,
                $p->status,
                array_map(static fn (string $id): string => ($entity = $entities->get($id)) === null ? $id : $entity->reference, $p->entities),
                $p->windowFrom?->toIso8601String(),
                $p->windowUntil?->toIso8601String(),
                $p->conclusion,
            );
        }, $revisions, $payloads);
    }

    /**
     * The Entities these ids mean today, keyed by the id as stored: a merged Entity is the one it was merged into (one hop, ADR 0047),
     * with its current Revision and author loaded.
     *
     * @param  list<string>  $ids
     * @return Collection<string, Entity>
     */
    public function entities(array $ids): Collection
    {
        $stored = Entity::query()->whereIn('id', array_values(array_unique($ids)))->get()->keyBy('id');
        $targets = Entity::query()->whereIn('id', $stored->pluck('merged_into')->filter()->unique()->all())->get()->keyBy('id');
        /** @var Collection<string, Entity> $resolved */
        $resolved = $stored->map(static fn (Entity $entity): Entity => $entity->merged_into === null ? $entity : $targets->get($entity->merged_into, $entity));
        $resolved->unique('id')->load('current.author');

        return $resolved;
    }

    /**
     * @param  Collection<string, Entity>  $entities
     * @return list<InvestigationEntityData>
     */
    private function scope(InvestigationPayload $payload, Collection $entities): array
    {
        $shown = [];
        foreach ($payload->entities as $id) {
            $entity = $entities->get($id);
            $current = $entity?->current;
            if ($entity === null || ! $current instanceof EntityRevision || isset($shown[$entity->id])) {
                continue;
            }
            $shown[$entity->id] = new InvestigationEntityData($entity->id, $entity->reference, $current->typed()->name, $current->typed()->kind);
        }

        return array_values($shown);
    }
}
