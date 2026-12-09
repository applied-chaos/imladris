<?php

declare(strict_types=1);

namespace App\Actions;

use App\Incidents\Incident;
use App\References\ReferenceType;
use App\Revisions\RevisedRecord;
use App\Revisions\Revision;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Something staff or an Agent did or planned to do in response to an Incident (glossary: Action). Content lives in
 * `ActionRevision`s; `action_targets` and `action_observations` are the flattened copy of the current Revision's links.
 *
 * @property string $incident_id
 * @property-read Incident $incident
 *
 * @extends RevisedRecord<ActionRevision>
 */
final class Action extends RevisedRecord
{
    protected $table = 'actions';

    public static function referenceType(): ReferenceType
    {
        return ReferenceType::Action;
    }

    public static function revisionClass(): string
    {
        return ActionRevision::class;
    }

    /** @return BelongsTo<Incident, $this> */
    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class);
    }

    /** @param ActionRevision $revision */
    public function revisionAppended(Revision $revision): void
    {
        $payload = $revision->typed();

        DB::table('action_targets')->where('action_id', $this->id)->delete();
        DB::table('action_observations')->where('action_id', $this->id)->delete();
        DB::table('action_targets')->insert(array_map(fn (string $entityId): array => ['id' => (string) Str::uuid7(), 'action_id' => $this->id, 'entity_id' => $entityId], $payload->targets));
        DB::table('action_observations')->insert(array_map(fn (string $observationId): array => ['id' => (string) Str::uuid7(), 'action_id' => $this->id, 'observation_id' => $observationId], $payload->supporting));
    }

    /** The Incident's Action named by id or `ACT-n`, with its Incident loaded; 404 otherwise. */
    public static function inIncident(Incident $incident, string $reference): self
    {
        return self::query()->with('incident')->where('incident_id', $incident->id)->whereIdOrReference($reference)->first() ?? throw new NotFoundHttpException;
    }
}
