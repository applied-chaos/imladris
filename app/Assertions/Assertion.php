<?php

declare(strict_types=1);

namespace App\Assertions;

use App\Incidents\Incident;
use App\References\ReferenceType;
use App\Revisions\RevisedRecord;
use App\Revisions\Revision;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A claim about what happened or what is true of an Entity (`AST-n`, ADR 0041, 0045). Content lives in `AssertionRevision`s;
 * `type`, the interval and `withdrawn` are the current Revision's, copied here to filter and sort, and `assertion_links` holds the
 * links of every Revision. Write only through `Assertions`.
 *
 * @property string $incident_id
 * @property AssertionType $type
 * @property CarbonImmutable|null $occurred_earliest
 * @property CarbonImmutable|null $occurred_latest
 * @property bool $withdrawn
 * @property-read Incident $incident
 * @property-read Collection<int, AssessmentRecord> $assessments
 *
 * @extends RevisedRecord<AssertionRevision>
 */
final class Assertion extends RevisedRecord
{
    protected $table = 'assertions';

    public static function referenceType(): ReferenceType
    {
        return ReferenceType::Assertion;
    }

    public static function revisionClass(): string
    {
        return AssertionRevision::class;
    }

    /** The Incident's Assertion named by id or `AST-n`, with its Incident loaded; 404 otherwise. */
    public static function inIncident(Incident $incident, string $reference): self
    {
        return self::query()->with('incident')->where('incident_id', $incident->id)->whereIdOrReference($reference)->first() ?? throw new NotFoundHttpException;
    }

    protected function casts(): array
    {
        return [
            ...parent::casts(),
            'type' => AssertionType::class,
            'occurred_earliest' => 'immutable_datetime',
            'occurred_latest' => 'immutable_datetime',
            'withdrawn' => 'boolean',
        ];
    }

    /** @param AssertionRevision $revision */
    public function revisionAppended(Revision $revision): void
    {
        $payload = $revision->typed();

        $this->forceFill([
            'type' => $payload->type,
            'occurred_earliest' => $payload->occurred->earliest,
            'occurred_latest' => $payload->occurred->latest,
            'withdrawn' => $payload->withdrawn,
        ])->save();

        foreach ($payload->links as $link) {
            DB::table('assertion_links')->insert([
                'id' => Str::uuid7()->toString(),
                'assertion_id' => $this->id,
                'assertion_revision_id' => $revision->id,
                'relation' => $link->relation->value,
                'target_observation_id' => $link->observationId,
                'target_assertion_id' => $link->assertionId,
                'target_revision_id' => $link->revisionId,
            ]);
        }
    }

    /** @return BelongsTo<Incident, $this> */
    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class);
    }

    /** @return HasMany<AssessmentRecord, $this> */
    public function assessments(): HasMany
    {
        return $this->hasMany(AssessmentRecord::class, 'assertion_id')->orderBy('recorded_at');
    }

    /** The Principal who proposed it: the author of Revision 1, the only one who may withdraw it. */
    public function proposerId(): string
    {
        $author = AssertionRevision::query()->where('record_id', $this->id)->where('number', 1)->value('author_id');
        assert(is_string($author));

        return $author;
    }
}
