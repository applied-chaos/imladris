<?php

declare(strict_types=1);

namespace App\Findings;

use App\Citations\Citation;
use App\Citations\Citations;
use App\Citations\ClaimType;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Observations\Codes;
use App\Observations\Relationship;
use App\Observations\Verdict;
use App\Records\Record;
use App\Records\ReviewState;
use App\Records\StaleRecord;
use App\ReferenceData\ReferenceLink;
use App\Timeline\Event;
use App\Timeline\EventKind;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Stating Findings and citing Evidence, Relationships and other Findings for them. */
final class Findings
{
    public function __construct(private readonly Citations $citations) {}

    /** @throws NotFoundHttpException */
    public function find(Incident $incident, string $code): Finding
    {
        return Finding::query()->where('incident_id', $incident->id)->where('code', $code)->first()
            ?? throw new NotFoundHttpException('Finding not found');
    }

    /**
     * @param  list<NewFindingCitation>  $cites
     *
     * @throws ValidationException
     * @throws ConflictHttpException
     */
    public function record(Incident $incident, string $statement, string $narrative, ?int $confidence, array $cites, Principal $author): Finding
    {
        return DB::transaction(function () use ($incident, $statement, $narrative, $confidence, $cites, $author): Finding {
            $finding = Finding::query()->create([
                'incident_id' => $incident->id,
                'code' => Codes::next($incident, 'FD', 'findings'),
                'statement' => $statement,
                'narrative' => $narrative,
                'confidence' => $confidence,
                'review_state' => ReviewState::initialFor($author),
                'author_id' => $author->id,
            ]);
            foreach ($cites as $i => $cite) {
                $this->cite($incident, $finding, $cite, $author, "citations.{$i}.target");
            }

            return $finding;
        });
    }

    /**
     * @param  array<string, mixed>  $changes  statement, narrative and confidence, only those being changed
     *
     * @throws StaleRecord
     */
    public function edit(Finding $finding, int $version, array $changes, Principal $author): Finding
    {
        return $finding->change($version, $changes, $author);
    }

    /**
     * Cites Evidence (through `Citations`) or another record, and returns the id of the new Citation.
     *
     * @throws ValidationException
     * @throws ConflictHttpException
     */
    public function cite(Incident $incident, Finding $finding, NewFindingCitation $cite, Principal $author, string $field = 'target'): string
    {
        $type = $cite->linkTarget();
        if ($type === null) {
            return $this->citations->add($incident, ClaimType::Finding, $finding->id, $cite->asEvidenceCitation(), $author, $field)->id;
        }

        if ($type === LinkTarget::Event && Event::query()->where('incident_id', $incident->id)->where('code', $cite->target)->where('kind', EventKind::IncidentStatus->value)->exists()) {
            throw ValidationException::withMessages([$field => ["{$cite->target} records an Incident Status change, which is a decision and not Evidence; cite the Evidence behind it."]]);
        }
        $target = $this->target($incident, $type, $cite->target) ?? throw ValidationException::withMessages([$field => ["{$cite->target} is not in this Incident."]]);
        if ($type === LinkTarget::Finding && $target === $finding->id) {
            throw ValidationException::withMessages([$field => ["{$finding->code} cannot cite itself."]]);
        }
        if (FindingLink::query()->where('finding_id', $finding->id)->where('target_type', $type)->where('target_id', $target)->exists()) {
            throw new ConflictHttpException("{$finding->code} already cites {$cite->target}.");
        }

        return FindingLink::query()->create([
            'incident_id' => $incident->id,
            'finding_id' => $finding->id,
            'target_type' => $type,
            'target_id' => $target,
            'stance' => $cite->stance,
            'locator' => $cite->locator,
            'excerpt' => $cite->excerpt,
            'author_id' => $author->id,
        ])->id;
    }

    /**
     * Withdraws a Citation of the Finding, whether of Evidence or of another record.
     *
     * @throws StaleRecord
     * @throws NotFoundHttpException
     */
    public function uncite(Finding $finding, string $citationId, int $version, Principal $author): void
    {
        $found = $this->citation($finding, $citationId) ?? throw new NotFoundHttpException('Citation not found');
        $found->tombstone($version, $author);
    }

    /** The live Citation or FindingLink with this id on the Finding. */
    public function citation(Finding $finding, string $citationId): Citation|FindingLink|null
    {
        return FindingLink::query()->where('finding_id', $finding->id)->whereKey($citationId)->first()
            ?? Citation::query()->on(ClaimType::Finding, $finding->id)->whereKey($citationId)->first();
    }

    /**
     * Removes the Finding and its Citations; they stay in the audit log. Refused while another Finding cites it.
     *
     * @throws StaleRecord
     * @throws ConflictHttpException
     */
    public function delete(Finding $finding, int $version, Principal $author): void
    {
        DB::transaction(function () use ($finding, $version, $author): void {
            $finding->tombstone($version, $author);

            $citing = FindingLink::query()->where('target_type', LinkTarget::Finding)->where('target_id', $finding->id)->pluck('finding_id');
            $codes = Finding::query()->whereIn('id', $citing)->orderBy('code')->get(['code'])->map(static fn (Finding $f): string => $f->code)->all();
            if ($codes !== []) {
                throw new ConflictHttpException('Cited by '.implode(', ', $codes).'; remove those Citations first.');
            }

            $owned = [
                ...FindingLink::query()->where('finding_id', $finding->id)->get()->all(),
                ...Citation::query()->on(ClaimType::Finding, $finding->id)->get()->all(),
            ];
            array_map(static fn (Record $r): Record => $r->tombstone($r->version, $author), $owned);
        });
    }

    private function target(Incident $incident, LinkTarget $type, string $code): ?string
    {
        $class = match ($type) {
            LinkTarget::Relationship => Relationship::class,
            LinkTarget::Finding => Finding::class,
            LinkTarget::Verdict => Verdict::class,
            LinkTarget::ReferenceLink => ReferenceLink::class,
            LinkTarget::Event => Event::class,
        };
        $id = $class::query()->where('incident_id', $incident->id)->where('code', $code)->value('id');

        return is_string($id) ? $id : null;
    }
}
