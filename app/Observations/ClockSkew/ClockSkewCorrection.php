<?php

declare(strict_types=1);

namespace App\Observations\ClockSkew;

use App\Entities\Entity;
use App\Evidence\EvidenceItem;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Records\Record;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A recorded offset between one source's clock and real time over a window (ADR 0046). The source is an Evidence Item or
 * an Entity. `offset_seconds` is added to a stored time to get the real one (a clock four minutes fast is -240); the window
 * is `[valid_from, valid_until)` in stored time. Views apply it; stored times are never rewritten.
 *
 * @property string $incident_id
 * @property string|null $entity_id
 * @property string|null $evidence_item_id
 * @property int $offset_seconds
 * @property CarbonImmutable $valid_from
 * @property CarbonImmutable $valid_until
 * @property string $rationale
 * @property-read Incident $incident
 * @property-read Entity|null $entity
 * @property-read EvidenceItem|null $item
 * @property-read Principal|null $author
 */
final class ClockSkewCorrection extends Record
{
    protected $table = 'clock_skew_corrections';

    /** Relations the response shows. */
    public const array RELATIONS = ['incident', 'entity.current', 'item', 'author'];

    public function sourceReference(): string
    {
        $source = $this->item ?? $this->entity;

        return $source === null ? '' : $source->reference;
    }

    /** Whether the stored time falls inside the window. */
    public function covers(CarbonImmutable $time): bool
    {
        return $time >= $this->valid_from && $time < $this->valid_until;
    }

    /** @return BelongsTo<Incident, $this> */
    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class);
    }

    /** @return BelongsTo<Entity, $this> */
    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }

    /** @return BelongsTo<EvidenceItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(EvidenceItem::class, 'evidence_item_id');
    }

    /** @return BelongsTo<Principal, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'author_id');
    }

    protected function casts(): array
    {
        return [
            ...parent::casts(),
            'offset_seconds' => 'integer',
            'valid_from' => 'immutable_datetime',
            'valid_until' => 'immutable_datetime',
        ];
    }

    /** The Incident's live correction by id; 404 otherwise. */
    public static function inIncident(Incident $incident, string $id): self
    {
        return self::query()->where('incident_id', $incident->id)->whereKey($id)->first() ?? throw new NotFoundHttpException;
    }

    /**
     * The Incident's live corrections, oldest first.
     *
     * @return Builder<self>
     */
    public static function listing(Incident $incident): Builder
    {
        return self::query()->where('incident_id', $incident->id)->with(self::RELATIONS)->orderBy('id');
    }
}
