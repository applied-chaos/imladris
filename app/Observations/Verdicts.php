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
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Recording and withdrawing Verdicts. */
final class Verdicts
{
    public function __construct(private readonly ClaimCitations $citations) {}

    /** @throws NotFoundHttpException */
    public function find(Incident $incident, string $code): Verdict
    {
        return Verdict::query()->where('incident_id', $incident->id)->where('code', $code)->first()
            ?? throw new NotFoundHttpException('Verdict not found');
    }

    /**
     * @param  list<NewCitation>  $citations  at least one must support the Verdict
     *
     * @throws ValidationException
     */
    public function record(Incident $incident, Observation $observation, VerdictValue $value, ?int $confidence, array $citations, Principal $author): Verdict
    {
        return DB::transaction(function () use ($incident, $observation, $value, $confidence, $citations, $author): Verdict {
            $verdict = Verdict::query()->create([
                'incident_id' => $incident->id,
                'code' => Codes::next($incident, 'VD', 'verdicts'),
                'observation_id' => $observation->id,
                'verdict' => $value,
                'confidence' => $confidence,
                'review_state' => ReviewState::initialFor($author),
                'author_id' => $author->id,
            ]);
            $this->citations->addAll($incident, ClaimType::Verdict, $verdict->id, $citations, $author);

            return $verdict;
        });
    }

    /** @throws StaleRecord */
    public function withdraw(Verdict $verdict, int $version, Principal $author): void
    {
        DB::transaction(function () use ($verdict, $version, $author): void {
            $verdict->tombstone($version, $author);
            $this->citations->withdrawAll(ClaimType::Verdict, $verdict->id, $author);
        });
    }
}
