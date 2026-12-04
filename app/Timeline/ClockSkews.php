<?php

declare(strict_types=1);

namespace App\Timeline;

use App\Citations\Citation;
use App\Citations\Citations;
use App\Citations\ClaimType;
use App\Citations\NewCitation;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Models\PrincipalKind;
use App\Observations\Codes;
use App\Observations\Kind;
use App\Observations\Observation;
use App\Records\Record;
use App\Records\ReviewState;
use App\Records\StaleRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** A Host's Clock Skew: one live row per Host, replaced as a whole and backed by at least one Citation. */
final class ClockSkews
{
    public function __construct(private readonly Citations $citations) {}

    /** @throws NotFoundHttpException */
    public function host(Incident $incident, string $code): Observation
    {
        return Observation::query()->live()->where('incident_id', $incident->id)->where('kind', Kind::Host)->where('code', $code)->first()
            ?? throw new NotFoundHttpException('Host not found');
    }

    /** @throws NotFoundHttpException */
    public function forHost(Observation $host): ClockSkew
    {
        return ClockSkew::query()->where('host_id', $host->id)->first() ?? throw new NotFoundHttpException('The Host has no Clock Skew');
    }

    /**
     * Records the Host's Clock Skew, replacing the earlier one. Agents may not replace an accepted one.
     *
     * @param  non-empty-list<NewCitation>  $cites
     *
     * @throws ValidationException
     * @throws ConflictHttpException
     */
    public function replace(Incident $incident, Observation $host, int $offsetSeconds, string $note, array $cites, Principal $author): ClockSkew
    {
        return DB::transaction(function () use ($incident, $host, $offsetSeconds, $note, $cites, $author): ClockSkew {
            $live = ClockSkew::query()->where('host_id', $host->id)->lockForUpdate()->get();
            if ($author->kind === PrincipalKind::Agent && $live->contains(static fn (ClockSkew $s): bool => $s->review_state === ReviewState::Accepted)) {
                throw new ConflictHttpException('The Host has an accepted Clock Skew; a person has to replace it.');
            }
            foreach ($live as $old) {
                $this->retire($old, $author);
            }

            $skew = ClockSkew::query()->create([
                'incident_id' => $incident->id,
                'code' => Codes::next($incident, 'CS', 'clock_skews'),
                'host_id' => $host->id,
                'offset_seconds' => $offsetSeconds,
                'note' => $note,
                'review_state' => ReviewState::initialFor($author),
                'author_id' => $author->id,
            ]);
            foreach ($cites as $i => $cite) {
                $this->citations->add($incident, ClaimType::ClockSkew, $skew->id, $cite, $author, "citations.{$i}.evidence");
            }

            return $skew;
        });
    }

    /**
     * Removes the Clock Skew and its Citations; they stay in the audit log.
     *
     * @throws StaleRecord
     */
    public function clear(ClockSkew $skew, int $version, Principal $author): void
    {
        DB::transaction(function () use ($skew, $version, $author): void {
            $skew->tombstone($version, $author);
            $this->citationsOf($skew, $author);
        });
    }

    private function retire(ClockSkew $skew, Principal $author): void
    {
        $skew->tombstone($skew->version, $author);
        $this->citationsOf($skew, $author);
    }

    private function citationsOf(ClockSkew $skew, Principal $author): void
    {
        Citation::query()->on(ClaimType::ClockSkew, $skew->id)->get()
            ->each(static fn (Record $r): Record => $r->tombstone($r->version, $author));
    }
}
