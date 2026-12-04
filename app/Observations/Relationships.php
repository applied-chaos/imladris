<?php

declare(strict_types=1);

namespace App\Observations;

use App\Citations\ClaimCitations;
use App\Citations\ClaimType;
use App\Citations\NewCitation;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Records\Codes;
use App\Records\ReviewState;
use App\Records\StaleRecord;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Recording and withdrawing Relationships between the Observations of one Incident. */
final class Relationships
{
    public function __construct(private readonly Observations $observations, private readonly ClaimCitations $citations) {}

    /** @throws NotFoundHttpException */
    public function find(Incident $incident, string $code): Relationship
    {
        return Relationship::query()->where('incident_id', $incident->id)->where('code', $code)->first()
            ?? throw new NotFoundHttpException('Relationship not found');
    }

    /**
     * @param  list<NewCitation>  $citations
     *
     * @throws ValidationException
     */
    public function record(
        Incident $incident,
        RelationshipType $type,
        string $source,
        string $target,
        ?string $start,
        ?string $stop,
        ?int $confidence,
        string $description,
        array $citations,
        Principal $author,
    ): Relationship {
        $ends = [];
        foreach (['source' => $source, 'target' => $target] as $field => $code) {
            try {
                $ends[$field] = $this->observations->find($incident, $code);
            } catch (NotFoundHttpException) {
                throw ValidationException::withMessages([$field => ["{$code} is not an Observation in this Incident."]]);
            }
        }
        if ($ends['source']->id === $ends['target']->id) {
            throw ValidationException::withMessages(['target' => ['A Relationship needs two different Observations.']]);
        }
        if (! $type->allows($ends['source']->kind, $ends['target']->kind)) {
            throw ValidationException::withMessages(['type' => ["{$type->value} cannot join a {$ends['source']->kind->value} to a {$ends['target']->kind->value}; use related-to."]]);
        }

        return DB::transaction(function () use ($incident, $type, $ends, $start, $stop, $confidence, $description, $citations, $author): Relationship {
            $relationship = Relationship::query()->create([
                'incident_id' => $incident->id,
                'code' => Codes::next($incident, 'RL', 'relationships'),
                'type' => $type->value,
                'source_id' => $ends['source']->id,
                'target_id' => $ends['target']->id,
                'start_time' => $start === null ? null : Carbon::parse($start),
                'stop_time' => $stop === null ? null : Carbon::parse($stop),
                'confidence' => $confidence,
                'description' => $description,
                'review_state' => ReviewState::initialFor($author),
                'author_id' => $author->id,
            ]);
            $this->citations->addAll($incident, ClaimType::Relationship, $relationship->id, $citations, $author);

            return $relationship;
        });
    }

    /**
     * @throws StaleRecord
     * @throws ConflictHttpException
     */
    public function withdraw(Relationship $relationship, int $version, Principal $author): void
    {
        if ($relationship->type === RelationshipType::DuplicateOf->value) {
            throw new ConflictHttpException('A duplicate-of Relationship is recorded by a Merge; reverse the Merge instead.');
        }
        DB::transaction(function () use ($relationship, $version, $author): void {
            $relationship->tombstone($version, $author);
            $this->citations->withdrawAll(ClaimType::Relationship, $relationship->id, $author);
        });
    }
}
