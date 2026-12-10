<?php

declare(strict_types=1);

namespace App\Redactions;

use App\Incidents\Incident;
use App\Models\Principal;
use App\Purges\Purge;
use App\Records\Record;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * An Assertion or Published Report that may quote content a Purge removed, waiting for a Reviewer to look at it and clear it (ADR 0053).
 *
 * @property string $incident_id
 * @property RedactionSubject $subject_type
 * @property string $subject_id
 * @property string $subject_reference
 * @property string $purge_id
 * @property string $purged_reference
 * @property CarbonImmutable|null $cleared_at
 * @property string|null $cleared_by
 * @property string|null $note
 * @property-read Incident $incident
 * @property-read Principal|null $clearer
 */
final class RedactionReview extends Record
{
    protected $table = 'redaction_reviews';

    public const array RELATIONS = ['incident', 'clearer'];

    /** @return BelongsTo<Incident, $this> */
    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class);
    }

    /** @return BelongsTo<Principal, $this> */
    public function clearer(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'cleared_by');
    }

    /** @return BelongsTo<Purge, $this> */
    public function purge(): BelongsTo
    {
        return $this->belongsTo(Purge::class);
    }

    protected function casts(): array
    {
        return [...parent::casts(), 'subject_type' => RedactionSubject::class, 'cleared_at' => 'immutable_datetime'];
    }

    public static function inIncident(Incident $incident, string $id): self
    {
        return self::query()->where('incident_id', $incident->id)->whereKey($id)->first() ?? throw new NotFoundHttpException;
    }

    /** @return Builder<self> */
    public static function listing(Incident $incident, bool $openOnly): Builder
    {
        return self::query()->where('incident_id', $incident->id)->with(self::RELATIONS)
            ->when($openOnly, static fn (Builder $q) => $q->whereNull('cleared_at'))->orderBy('created_at')->orderBy('id');
    }
}
