<?php

declare(strict_types=1);

namespace App\ReferenceData;

use App\Citations\ClaimCitations;
use App\Citations\ClaimType;
use App\Citations\NewCitation;
use App\Findings\Finding;
use App\Http\CodedConflict;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Nvd\NvdVulnerabilities;
use App\Observations\Kind;
use App\Observations\Observation;
use App\Observations\Observations;
use App\Records\Codes;
use App\Records\ReviewState;
use App\Records\StaleRecord;
use App\Timeline\Event;
use App\Timeline\EventKind;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Recording and withdrawing an Incident's links to Reference Data. */
final class ReferenceLinks
{
    public function __construct(
        private readonly Observations $observations,
        private readonly ReferenceItems $items,
        private readonly ClaimCitations $citations,
        private readonly NvdVulnerabilities $nvd,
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
        [$sourceType, $sourceId] = $this->source($incident, $type, $source);
        $this->nvd->ensureIfCve($reference, $author, 'reference');
        try {
            $item = $this->items->find($reference);
        } catch (NotFoundHttpException) {
            throw ValidationException::withMessages(['reference' => ["{$reference} is not in Reference Data."]]);
        }
        if (! in_array($item->kind, $type->targets(), true)) {
            $names = implode(', ', array_map(static fn (RefKind $k): string => $k->value, $type->targets()));
            throw ValidationException::withMessages(['reference' => ["{$type->value} links to one of: {$names}."]]);
        }

        try {
            return DB::transaction(function () use ($incident, $type, $sourceType, $sourceId, $item, $confidence, $description, $citations, $author): ReferenceLink {
                $clash = ReferenceLink::query()->where('incident_id', $incident->id)->where('type', $type)
                    ->where('source_type', $sourceType)->where('source_id', $sourceId)->where('reference_id', $item->id)->value('code');
                if (is_string($clash)) {
                    throw new CodedConflict("Already recorded in this Incident as {$clash}.", [$clash]);
                }
                $link = ReferenceLink::query()->create([
                    'incident_id' => $incident->id,
                    'code' => Codes::next($incident, 'LK', 'reference_links'),
                    'type' => $type,
                    'source_type' => $sourceType,
                    'source_id' => $sourceId,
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

    /**
     * Code and name of each link's source record, by link id.
     *
     * @param  iterable<ReferenceLink>  $links
     * @return array<string, array{code: string, name: string}>
     */
    public static function sources(iterable $links): array
    {
        $links = [...$links];
        $idsOf = static fn (LinkSource $kind): array => array_values(array_map(static fn (ReferenceLink $l): string => $l->source_id, array_filter($links, static fn (ReferenceLink $l): bool => $l->source_type === $kind)));
        $observations = Observation::query()->whereIn('id', $idsOf(LinkSource::Observation))->get()->keyBy('id');
        $events = Event::query()->whereIn('id', $idsOf(LinkSource::Event))->get()->keyBy('id');
        $findings = Finding::query()->whereIn('id', $idsOf(LinkSource::Finding))->get()->keyBy('id');

        $out = [];
        foreach ($links as $link) {
            $source = match ($link->source_type) {
                LinkSource::Observation => $observations->get($link->source_id),
                LinkSource::Event => $events->get($link->source_id),
                LinkSource::Finding => $findings->get($link->source_id),
            };
            $out[$link->id] = match (true) {
                $source instanceof Event => ['code' => $source->code, 'name' => $source->description],
                $source instanceof Finding => ['code' => $source->code, 'name' => $source->statement],
                $source instanceof Observation => ['code' => $source->code, 'name' => $source->name],
                default => throw new LogicException("{$link->code} has no source record."),
            };
        }

        return $out;
    }

    /**
     * @return array{LinkSource, string} the kind and id of the record a link comes from
     *
     * @throws ValidationException
     */
    private function source(Incident $incident, LinkType $type, string $code): array
    {
        if (str_starts_with($code, 'EVT-')) {
            $event = Event::query()->where('incident_id', $incident->id)->where('code', $code)->where('kind', '!=', EventKind::IncidentStatus->value)->first()
                ?? throw ValidationException::withMessages(['source' => ["{$code} is not an Event in this Incident."]]);
            if (! in_array(LinkSource::Event, $type->sources(), true)) {
                throw ValidationException::withMessages(['source' => ["An Event cannot be the source of a {$type->value} link."]]);
            }

            return [LinkSource::Event, $event->id];
        }

        if (str_starts_with($code, 'FD-')) {
            $finding = Finding::query()->where('incident_id', $incident->id)->where('code', $code)->first()
                ?? throw ValidationException::withMessages(['source' => ["{$code} is not a Finding in this Incident."]]);
            if (! in_array(LinkSource::Finding, $type->sources(), true)) {
                throw ValidationException::withMessages(['source' => ["A Finding cannot be the source of a {$type->value} link."]]);
            }

            return [LinkSource::Finding, $finding->id];
        }

        try {
            $observation = $this->observations->find($incident, $code);
        } catch (NotFoundHttpException) {
            throw ValidationException::withMessages(['source' => ["{$code} is not an Observation in this Incident."]]);
        }
        if (! in_array($observation->kind, $type->observationKinds(), true)) {
            $kinds = implode(' or ', array_map(static fn (Kind $k): string => $k->value, $type->observationKinds()));
            throw ValidationException::withMessages(['source' => ["A {$type->value} link comes from a {$kinds} Observation".($type->sources() === [LinkSource::Observation] ? '.' : ', an Event or a Finding.')]]);
        }

        return [LinkSource::Observation, $observation->id];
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
