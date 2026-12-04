<?php

declare(strict_types=1);

namespace App\ReferenceData;

use App\Citations\ClaimCitations;
use App\Citations\ClaimType;
use App\Citations\NewCitation;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Observations\Codes;
use App\Observations\Kind;
use App\Observations\Observations;
use App\Records\ReviewState;
use App\Records\StaleRecord;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Recording and withdrawing an Incident's links to Reference Data. */
final class ReferenceLinks
{
    public function __construct(
        private readonly Observations $observations,
        private readonly ReferenceItems $items,
        private readonly ClaimCitations $citations,
    ) {}

    /** @throws NotFoundHttpException */
    public function find(Incident $incident, string $code): ReferenceLink
    {
        return ReferenceLink::query()->where('incident_id', $incident->id)->where('code', $code)->first()
            ?? throw new NotFoundHttpException('Link not found');
    }

    /**
     * @param  list<NewCitation>  $citations
     *
     * @throws ValidationException
     * @throws ConflictHttpException
     */
    public function record(Incident $incident, LinkType $type, string $source, string $reference, ?int $confidence, string $description, array $citations, Principal $author): ReferenceLink
    {
        try {
            $observation = $this->observations->find($incident, $source);
        } catch (NotFoundHttpException) {
            throw ValidationException::withMessages(['source' => ["{$source} is not an Observation in this Incident."]]);
        }
        try {
            $item = $this->items->find($reference);
        } catch (NotFoundHttpException) {
            throw ValidationException::withMessages(['reference' => ["{$reference} is not in Reference Data."]]);
        }
        if ($observation->kind !== Kind::ThreatActor) {
            throw ValidationException::withMessages(['source' => ['Only a Threat Actor can link to Reference Data.']]);
        }
        if ($item->kind !== $type->target()) {
            throw ValidationException::withMessages(['reference' => ["{$type->value} links to an {$type->target()->value}."]]);
        }

        try {
            return DB::transaction(function () use ($incident, $type, $observation, $item, $confidence, $description, $citations, $author): ReferenceLink {
                $clash = ReferenceLink::query()->where('incident_id', $incident->id)->where('type', $type)
                    ->where('source_type', LinkSource::Observation)->where('source_id', $observation->id)->where('reference_id', $item->id)->value('code');
                if (is_string($clash)) {
                    throw new ConflictHttpException("Already recorded in this Incident as {$clash}.");
                }
                $link = ReferenceLink::query()->create([
                    'incident_id' => $incident->id,
                    'code' => Codes::next($incident, 'LK', 'reference_links'),
                    'type' => $type,
                    'source_type' => LinkSource::Observation,
                    'source_id' => $observation->id,
                    'reference_id' => $item->id,
                    'confidence' => $confidence,
                    'description' => $description,
                    'review_state' => ReviewState::initialFor($author),
                    'author_id' => $author->id,
                ]);
                $this->citations->addAll($incident, ClaimType::ReferenceLink, $link->id, $citations, $author);

                return $link;
            });
        } catch (UniqueConstraintViolationException) {
            throw new ConflictHttpException('Already recorded in this Incident.');
        }
    }

    /** @throws StaleRecord */
    public function withdraw(ReferenceLink $link, int $version, Principal $author): void
    {
        DB::transaction(function () use ($link, $version, $author): void {
            $link->tombstone($version, $author);
            $this->citations->withdrawAll(ClaimType::ReferenceLink, $link->id, $author);
        });
    }
}
