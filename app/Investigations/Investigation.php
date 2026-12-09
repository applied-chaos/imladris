<?php

declare(strict_types=1);

namespace App\Investigations;

use App\Incidents\Incident;
use App\References\ReferenceType;
use App\Revisions\RevisedRecord;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A line of inquiry in an Incident: a question, its scope and where it stands (glossary: Investigation). Content lives in
 * `InvestigationRevision`s; Open Questions and links to Agent Runs and Assertions are their own rows.
 *
 * @property string $incident_id
 * @property-read Incident $incident
 * @property-read Collection<int, OpenQuestion> $openQuestions
 * @property-read Collection<int, InvestigationLink> $links
 *
 * @extends RevisedRecord<InvestigationRevision>
 */
final class Investigation extends RevisedRecord
{
    protected $table = 'investigations';

    public static function referenceType(): ReferenceType
    {
        return ReferenceType::Investigation;
    }

    public static function revisionClass(): string
    {
        return InvestigationRevision::class;
    }

    /** @return BelongsTo<Incident, $this> */
    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class);
    }

    /** @return HasMany<OpenQuestion, $this> */
    public function openQuestions(): HasMany
    {
        return $this->hasMany(OpenQuestion::class)->orderBy('created_at')->orderBy('id');
    }

    /** @return HasMany<InvestigationLink, $this> */
    public function links(): HasMany
    {
        return $this->hasMany(InvestigationLink::class)->orderBy('created_at')->orderBy('id');
    }

    /** The Incident's Investigation named by id or `INV-n`, with its Incident loaded; 404 otherwise. */
    public static function inIncident(Incident $incident, string $reference): self
    {
        return self::query()->with('incident')->where('incident_id', $incident->id)->whereIdOrReference($reference)->first() ?? throw new NotFoundHttpException;
    }

    /**
     * The Incident's Investigations by reference, optionally those whose current Revision has `$status`.
     *
     * @return Builder<self>
     */
    public static function listing(Incident $incident, ?InvestigationStatus $status = null): Builder
    {
        $query = self::query()->select('investigations.*')->with(['current.author', 'incident'])
            ->join('investigation_revisions as current_revision', 'current_revision.id', '=', 'investigations.current_revision_id')
            ->where('investigations.incident_id', $incident->id)
            ->orderBy('investigations.reference_number');
        $status === null || $query->whereRaw("current_revision.payload->>'status' = ?", [$status->value]);

        return $query;
    }
}
