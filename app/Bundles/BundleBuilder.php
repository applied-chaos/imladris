<?php

declare(strict_types=1);

namespace App\Bundles;

use App\Actions\CourseOfAction;
use App\Actions\CourseOfActionTarget;
use App\Categories\Categories;
use App\Citations\Citation;
use App\Citations\ClaimType;
use App\Evidence\Evidence;
use App\Evidence\EvidenceAccess;
use App\Findings\Finding;
use App\Findings\FindingCitation;
use App\Incidents\Incident;
use App\Indicators\Indicator;
use App\Observations\Kind;
use App\Observations\Observation;
use App\Observations\Relationship;
use App\Observations\RelationshipType;
use App\Observations\Verdict;
use App\Records\Record;
use App\Records\ReviewState;
use App\ReferenceData\LinkSource;
use App\ReferenceData\ReferenceLink;
use App\Tags\Tags;
use App\Timeline\ClockSkew;
use App\Timeline\Event;
use App\Timeline\EventLink;
use App\Timeline\EventLinkRole;
use Illuminate\Support\Collection;

/**
 * An Incident as an Import Bundle (ADR 0005, 0019) that re-imports into a new Incident. Restricted Evidence and its
 * Citations are left out and counted; markings are written in full so nothing comes back looser.
 */
final class BundleBuilder
{
    public const string VERSION = '2.2';

    private const string LOCAL_PREFIX = 'x:';

    /** @var array<string, Evidence> */
    private array $evidence = [];

    /** @var list<string> */
    private array $restricted = [];

    /** @var array<string, string> */
    private array $ids = [];

    /** Restricted Evidence items and Citations to them left out of the last bundle built. */
    public int $withheldEvidence = 0;

    public int $withheldCitations = 0;

    /** @var array<string, list<string>> */
    private array $tags = [];

    /** @var array<string, string> */
    private array $categories = [];

    public function __construct(private readonly Tags $tagService, private readonly Categories $categoryService) {}

    /** @return array{bundle_version: string, source: string, records: list<array<string, mixed>>} */
    public function build(Incident $incident): array
    {
        $this->evidence = [];
        foreach (Evidence::query()->where('incident_id', $incident->id)->get() as $item) {
            $this->evidence[$item->id] = $item;
        }
        $this->restricted = array_keys(EvidenceAccess::named(array_keys($this->evidence)));
        $this->withheldEvidence = count($this->restricted);
        $this->withheldCitations = 0;

        $observations = Observation::query()->live()->with(['host', 'target', 'referenceRows.referenced'])->where('incident_id', $incident->id)->orderBy('code')->get();
        $skews = ClockSkew::query()->where('incident_id', $incident->id)->orderBy('code')->get();
        $events = Event::query()->where('incident_id', $incident->id)->where('kind', '!=', 'incident_status')->orderBy('code')->get();
        $relationships = Relationship::query()->where('incident_id', $incident->id)->where('type', '!=', RelationshipType::DuplicateOf->value)->orderBy('code')->get();
        $verdicts = Verdict::query()->where('incident_id', $incident->id)->orderBy('code')->get();
        $links = ReferenceLink::query()->with('reference')->where('incident_id', $incident->id)->orderBy('code')->get();
        $actions = CourseOfAction::query()->with(['targets.observation', 'targets.reference'])->where('incident_id', $incident->id)->orderBy('code')->get();
        $indicators = Indicator::query()->with(['links.observation', 'links.reference'])->where('incident_id', $incident->id)->orderBy('code')->get();
        $findings = Finding::query()->where('incident_id', $incident->id)->orderBy('code')->get();

        foreach ([$observations, $skews, $events, $relationships, $verdicts, $links, $actions, $indicators, $findings] as $group) {
            foreach ($group as $record) {
                $this->ids[$record->id] = self::bundleId($record);
            }
        }
        $this->tags = [];
        $this->categories = [];
        $all = [$observations, $skews, $events, $relationships, $verdicts, $links, $actions, $indicators, $findings];
        foreach ($this->tagService->forRecords($this->flatten($all)) as $id => $uses) {
            $this->tags[$id] = array_map(static fn ($t): string => $t->name, $uses);
        }
        foreach ($this->categoryService->forRecords([...$observations, ...$events]) as $id => $category) {
            $this->categories[$id] = $category['name'];
        }
        $live = array_flip(array_map(static fn (Observation $o): string => $o->id, $observations->all()));

        $records = [];
        $cites = $this->citationsFor(ClaimType::Observation, $observations);
        foreach ($observations as $o) {
            $data = ['kind' => $o->kind->value, ...$o->facts()];
            $pointed = ['host' => $o->host_id, 'target' => $o->target_id, ...$o->referenceIds()];
            foreach (array_keys($o->kind->definition()->references()) as $field) {
                $id = $pointed[$field] ?? null;
                if (is_array($id)) {
                    $data[$field] = array_map(fn (string $one): string => $this->ids[$one] ?? $one, $id);
                } elseif ($id !== null && isset($data[$field])) {
                    $data[$field] = $this->ids[$id] ?? $data[$field];
                }
            }
            $records[] = ['type' => 'observation', 'id' => $this->ids[$o->id], 'data' => $data, ...$this->claim($o, $o->review_state, $incident, $cites[$o->id] ?? [])];
        }

        $cites = $this->citationsFor(ClaimType::ClockSkew, $skews);
        foreach ($skews as $c) {
            if (isset($live[$c->host_id])) {
                $records[] = ['type' => 'clock_skew', 'id' => $this->ids[$c->id], 'host' => $this->ids[$c->host_id], 'offset_seconds' => $c->offset_seconds, 'note' => $c->note, ...$this->claim($c, $c->review_state, $incident, $cites[$c->id] ?? [])];
            }
        }

        $cites = $this->citationsFor(ClaimType::Event, $events);
        $linked = [];
        $roles = [];
        foreach (EventLink::query()->with('observation')->whereIn('event_id', $events->pluck('id'))->orderBy('created_at')->orderBy('id')->get() as $link) {
            if (! isset($live[$link->observation_id])) {
                continue;
            }
            $link->role === EventLinkRole::Involved
                ? $linked[$link->event_id][] = $link->observation
                : $roles[$link->event_id][$link->role->value][] = $this->ids[$link->observation_id];
        }
        foreach ($events as $e) {
            $observed = $linked[$e->id] ?? [];
            $isActor = static fn (Observation $o): bool => $o->kind === Kind::ThreatActor;
            $actors = array_values(array_filter($observed, $isActor));
            $plain = array_values(array_filter($observed, static fn (Observation $o): bool => ! $isActor($o)));
            $records[] = [
                'type' => 'event',
                'id' => $this->ids[$e->id],
                'title' => $e->title,
                ...($e->description === '' ? [] : ['description' => $e->description]),
                'time' => $e->starts_at->toIso8601ZuluString(),
                'end_time' => $e->ends_at?->toIso8601ZuluString(),
                'kind' => $e->kind->value,
                'precision' => $e->precision->value,
                'original_timestamp' => $e->original_timestamp,
                'source_zone' => $e->source_zone,
                'observations' => array_map(fn (Observation $o): string => $this->ids[$o->id], $plain),
                'threat_actors' => array_map(fn (Observation $o): string => $this->ids[$o->id], $actors),
                ...array_filter([
                    'sources' => $roles[$e->id][EventLinkRole::Source->value] ?? [],
                    'targets' => $roles[$e->id][EventLinkRole::Target->value] ?? [],
                    'actor_side' => $e->actor_side?->value,
                    'basis' => $e->basis?->value,
                    'confidence' => $e->confidence,
                ], static fn (mixed $v): bool => $v !== null && $v !== []),
                ...$this->claim($e, $e->review_state, $incident, $cites[$e->id] ?? []),
            ];
        }

        $cites = $this->citationsFor(ClaimType::Relationship, $relationships);
        foreach ($relationships as $r) {
            if (isset($live[$r->source_id], $live[$r->target_id])) {
                $records[] = [
                    'type' => 'relationship',
                    'id' => $this->ids[$r->id],
                    'relationship_type' => $r->type,
                    'source' => $this->ids[$r->source_id],
                    'target' => $this->ids[$r->target_id],
                    'description' => $r->description,
                    'confidence' => $r->confidence,
                    'start_time' => $r->start_time?->toIso8601ZuluString(),
                    'stop_time' => $r->stop_time?->toIso8601ZuluString(),
                    ...$this->claim($r, $r->review_state, $incident, $cites[$r->id] ?? []),
                ];
            }
        }

        $cites = $this->citationsFor(ClaimType::Verdict, $verdicts);
        foreach ($verdicts as $v) {
            if (isset($live[$v->observation_id])) {
                $records[] = ['type' => 'verdict', 'id' => $this->ids[$v->id], 'observation' => $this->ids[$v->observation_id], 'verdict' => $v->verdict->value, 'confidence' => $v->confidence, ...$this->claim($v, $v->review_state, $incident, $cites[$v->id] ?? [])];
            }
        }

        $cites = $this->citationsFor(ClaimType::ReferenceLink, $links);
        foreach ($links as $l) {
            $source = $this->ids[$l->source_id] ?? null;
            if ($source !== null && ($l->source_type !== LinkSource::Observation || isset($live[$l->source_id]))) {
                $records[] = ['type' => 'reference_link', 'id' => $this->ids[$l->id], 'link_type' => $l->type->value, 'source' => $source, 'reference' => $l->reference->code, 'description' => $l->description, 'confidence' => $l->confidence, ...$this->claim($l, $l->review_state, $incident, $cites[$l->id] ?? [])];
            }
        }

        $cites = $this->citationsFor(ClaimType::CourseOfAction, $actions);
        foreach ($actions as $a) {
            $targets = [];
            foreach ($a->targets->sortBy(['created_at', 'id']) as $t) {
                $code = $this->targetCode($t, $live);
                $code === null || $targets[] = ['relation' => $t->relation->value, 'code' => $code];
            }
            $records[] = [
                'type' => 'course_of_action',
                'id' => $this->ids[$a->id],
                'name' => $a->name,
                'description' => $a->description,
                'status' => $a->status->value,
                'due' => $a->due?->toDateString(),
                'done_at' => $a->done_at?->toIso8601ZuluString(),
                'confidence' => $a->confidence,
                'targets' => $targets,
                ...$this->claim($a, $a->review_state, $incident, $cites[$a->id] ?? []),
            ];
        }

        $cites = $this->citationsFor(ClaimType::Indicator, $indicators);
        foreach ($indicators as $i) {
            $links = ['based-on' => [], 'indicates' => []];
            foreach ($i->links->sortBy(['created_at', 'id']) as $l) {
                $code = $l->observation !== null ? (isset($live[$l->observation->id]) ? $this->ids[$l->observation->id] : null) : ($l->reference === null ? null : ($l->reference->external_id ?? $l->reference->code));
                $code === null || $links[$l->relation->value][] = $code;
            }
            $records[] = [
                'type' => 'indicator',
                'id' => $this->ids[$i->id],
                'name' => $i->name,
                'description' => $i->description,
                'pattern_type' => $i->pattern_type->value,
                'pattern' => $i->pattern,
                'pattern_version' => $i->pattern_version,
                'valid_from' => $i->valid_from->toIso8601ZuluString(),
                'valid_until' => $i->valid_until?->toIso8601ZuluString(),
                'indicator_types' => $i->indicator_types,
                'kill_chain_phases' => $i->kill_chain_phases,
                'confidence' => $i->confidence,
                'based_on' => $links['based-on'],
                'indicates' => $links['indicates'],
                ...$this->claim($i, $i->review_state, $incident, $cites[$i->id] ?? []),
            ];
        }

        $cites = $this->citationsFor(ClaimType::Finding, $findings);
        $targets = FindingCitation::query()->whereIn('finding_id', $findings->pluck('id'))->orderBy('created_at')->orderBy('id')->get()->groupBy('finding_id');
        foreach ($findings as $f) {
            $citations = array_map(static fn (array $c): array => ['target' => $c['evidence'], ...array_diff_key($c, ['evidence' => 1])], $cites[$f->id] ?? []);
            foreach ($targets->get($f->id, []) as $link) {
                if (isset($this->ids[$link->target_id])) {
                    $citations[] = ['target' => $this->ids[$link->target_id], 'stance' => $link->stance->value, 'locator' => $link->locator, 'excerpt' => $link->excerpt];
                }
            }
            $records[] = ['type' => 'finding', 'id' => $this->ids[$f->id], 'statement' => $f->statement, 'narrative' => $f->narrative, 'confidence' => $f->confidence, ...$this->claim($f, $f->review_state, $incident, [], $citations)];
        }

        return ['bundle_version' => self::VERSION, 'source' => "imladris export {$incident->code}", 'records' => $records];
    }

    /**
     * @param  list<array<string, mixed>>  $evidenceCitations
     * @param  list<array<string, mixed>>|null  $citations  replaces the Evidence Citations (Findings carry record targets too)
     * @return array<string, mixed>
     */
    private function claim(Record $record, ReviewState $state, Incident $incident, array $evidenceCitations, ?array $citations = null): array
    {
        return [
            'review_state' => $state->value,
            'tlp' => ($record->tlp ?? $incident->default_tlp)->value,
            'pap' => ($record->pap ?? $incident->default_pap)->value,
            'citations' => $citations ?? $evidenceCitations,
            ...(($this->tags[$record->id] ?? []) === [] ? [] : ['tags' => $this->tags[$record->id]]),
            ...(isset($this->categories[$record->id]) ? ['category' => $this->categories[$record->id]] : []),
        ];
    }

    /**
     * @param  list<Collection<int, covariant Record>>  $groups
     * @return list<Record>
     */
    private function flatten(array $groups): array
    {
        $out = [];
        foreach ($groups as $group) {
            foreach ($group as $record) {
                $out[] = $record;
            }
        }

        return $out;
    }

    /**
     * @param  Collection<int, covariant Record>  $claims
     * @return array<string, list<array<string, mixed>>> claim id to its Evidence Citations
     */
    private function citationsFor(ClaimType $type, Collection $claims): array
    {
        $out = [];
        foreach (Citation::query()->where('claim_type', $type)->whereIn('claim_id', $claims->pluck('id'))->orderBy('created_at')->orderBy('id')->get() as $c) {
            $item = $this->evidence[$c->evidence_id] ?? null;
            if ($item === null) {
                continue;
            }
            if (in_array($c->evidence_id, $this->restricted, true)) {
                $this->withheldCitations++;

                continue;
            }
            $out[$c->claim_id][] = ['evidence' => $item->code, 'sha256' => $item->sha256, 'stance' => $c->stance->value, 'locator' => $c->locator, 'excerpt' => $c->excerpt];
        }

        return $out;
    }

    /**
     * A target as a bundle names it: the bundle id of a live Observation, the code or ATT&CK/CVE id of a Reference Data item.
     * The owner is not exported, since the target Incident may not have that member.
     *
     * @param  array<string, int>  $live
     */
    private function targetCode(CourseOfActionTarget $target, array $live): ?string
    {
        if ($target->observation !== null) {
            return isset($live[$target->observation->id]) ? $this->ids[$target->observation->id] : null;
        }

        return $target->reference === null ? null : ($target->reference->external_id ?? $target->reference->code);
    }

    private static function bundleId(Record $record): string
    {
        $code = $record->getAttribute('code');
        assert(is_string($code));

        return self::LOCAL_PREFIX.$code;
    }
}
