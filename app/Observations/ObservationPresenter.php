<?php

declare(strict_types=1);

namespace App\Observations;

use App\Categories\Categories;
use App\Citations\Citation;
use App\Citations\ClaimType;
use App\Data\CitationData;
use App\Data\MergeCollisionData;
use App\Data\MergeData;
use App\Data\MergeFieldData;
use App\Data\MergeMoveData;
use App\Data\MergePreviewData;
use App\Data\MergeRecordData;
use App\Data\ObservationData;
use App\Data\ObservationDetailData;
use App\Data\ProposedMoveData;
use App\Data\RelationshipData;
use App\Data\RelationshipRefData;
use App\Evidence\EvidenceAccess;
use App\Models\Principal;
use App\Observations\Merge\FieldComparison;
use App\Observations\Merge\MergeMove;
use App\Observations\Merge\MergePreview;
use App\Records\Confidence;
use App\Records\Markings;
use App\Tags\Tags;
use App\Text\Markdown;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** Observations, Relationships, Citations and Merges as the API shows them. */
final class ObservationPresenter
{
    public function __construct(private readonly Tags $tags, private readonly Categories $categories) {}

    /**
     * @param  iterable<Observation>  $observations
     * @return list<ObservationData>
     */
    public function observations(iterable $observations): array
    {
        $items = (new Collection([...$observations]))->load(['author', 'host', 'target', 'mergedInto', 'referenceRows.referenced']);
        $counts = $this->relationshipCounts(array_values(array_map(static fn (Observation $o): string => $o->id, $items->all())));
        $marks = Markings::of($items);
        $domains = $this->urlDomains($items->all());
        $tags = $this->tags->forRecords($items);
        $categories = $this->categories->forRecords($items);

        return array_values($items->map(static fn (Observation $o): ObservationData => new ObservationData(
            $o->code,
            $o->kind,
            $o->name,
            (object) [...$o->facts(), ...(isset($domains[$o->id]) ? ['domain' => $domains[$o->id]] : [])],
            $o->author->username,
            $o->author->kind,
            $o->review_state,
            $o->created_at->toIso8601String(),
            $o->updated_at->toIso8601String(),
            $counts[$o->id] ?? 0,
            $o->mergedInto?->code,
            $o->version,
            $marks[$o->id]->tlp,
            $marks[$o->id]->pap,
            $marks[$o->id]->tlpInherited,
            $marks[$o->id]->papInherited,
            $tags[$o->id] ?? [],
            $categories[$o->id]['name'] ?? null,
            $categories[$o->id]['retired'] ?? false,
        ))->all());
    }

    /**
     * The code of the Domain Name or IP Address a URL's host names, found on read so it follows later records and Merges (ADR 0029).
     *
     * @param  array<array-key, Observation>  $items
     * @return array<string, string> URL Observation id to code
     */
    private function urlDomains(array $items): array
    {
        $hosts = [];
        foreach ($items as $o) {
            $host = $o->kind === Kind::Url ? Kinds\UrlKind::host(is_string($o->details['value'] ?? null) ? $o->details['value'] : '') : null;
            if ($host !== null) {
                $hosts[$o->id] = [$o->incident_id, $host];
            }
        }
        if ($hosts === []) {
            return [];
        }
        $found = Observation::query()->live()
            ->whereIn('incident_id', array_unique(array_column($hosts, 0)))
            ->whereIn('kind', [Kind::DomainName, Kind::IpAddress])
            ->whereIn('natural_key', array_unique(array_column($hosts, 1)))
            ->get(['incident_id', 'natural_key', 'code', 'kind']);
        $byKey = [];
        foreach ($found->sortBy(static fn (Observation $f): int => $f->kind === Kind::DomainName ? 0 : 1) as $f) {
            $byKey[$f->incident_id.'|'.$f->natural_key] ??= $f->code;
        }
        $domains = [];
        foreach ($hosts as $id => [$incident, $host]) {
            if (isset($byKey["{$incident}|{$host}"])) {
                $domains[$id] = $byKey["{$incident}|{$host}"];
            }
        }

        return $domains;
    }

    public function observation(Observation $observation): ObservationData
    {
        return $this->observations([$observation])[0];
    }

    public function detail(Observation $observation, Principal $viewer): ObservationDetailData
    {
        $relationships = $this->relationships(array_values(Merge\RelationshipsParticipant::touching($observation)->all()), $viewer);

        return ObservationDetailData::withLinks(
            $this->observation($observation),
            array_values(array_filter($relationships, static fn (RelationshipData $r): bool => $r->source->code === $observation->code)),
            array_values(array_filter($relationships, static fn (RelationshipData $r): bool => $r->target->code === $observation->code)),
            $this->citations(ClaimType::Observation, [$observation->id], $viewer)[$observation->id] ?? [],
        );
    }

    /**
     * @param  list<Relationship>  $relationships
     * @return list<RelationshipData>
     */
    public function relationships(array $relationships, Principal $viewer): array
    {
        $items = (new Collection($relationships))->load(['author', 'source', 'target']);
        $citations = $this->citations(ClaimType::Relationship, array_map(static fn (Relationship $r): string => $r->id, $relationships), $viewer);
        $marks = Markings::of($items);
        $tags = $this->tags->forRecords($items);

        return array_values($items->map(static fn (Relationship $r): RelationshipData => new RelationshipData(
            $r->code,
            $r->type,
            new RelationshipRefData($r->source->code, $r->source->kind, $r->source->name),
            new RelationshipRefData($r->target->code, $r->target->kind, $r->target->name),
            $r->start_time?->toIso8601String(),
            $r->stop_time?->toIso8601String(),
            $r->confidence,
            Confidence::label($r->confidence),
            $r->description,
            Markdown::toHtml($r->description),
            $r->author->username,
            $r->author->kind,
            $r->review_state,
            $r->created_at->toIso8601String(),
            $citations[$r->id] ?? [],
            $r->version,
            $marks[$r->id]->tlp,
            $marks[$r->id]->pap,
            $marks[$r->id]->tlpInherited,
            $marks[$r->id]->papInherited,
            $tags[$r->id] ?? [],
        ))->all());
    }

    /**
     * Live Citations per claim, oldest first. Restricted Evidence the viewer is not named on shows its code only.
     *
     * @param  list<string>  $claimIds
     * @return array<string, list<CitationData>>
     */
    public function citations(ClaimType $type, array $claimIds, Principal $viewer): array
    {
        $citations = Citation::query()->with(['evidence', 'author'])->where('claim_type', $type)->whereIn('claim_id', $claimIds)
            ->orderBy('created_at')->orderBy('id')->get();
        $hidden = EvidenceAccess::hiddenFrom($viewer, array_values(array_unique(array_map(static fn (Citation $c): string => $c->evidence_id, $citations->all()))));

        $grouped = [];
        foreach ($citations as $citation) {
            $grouped[$citation->claim_id][] = CitationData::fromCitation($citation, in_array($citation->evidence_id, $hidden, true));
        }

        return $grouped;
    }

    public function citation(Citation $citation, Principal $viewer): CitationData
    {
        $citation->loadMissing(['evidence', 'author']);

        return CitationData::fromCitation($citation, EvidenceAccess::hiddenFrom($viewer, [$citation->evidence_id]) !== []);
    }

    public function preview(Observation $absorbed, Observation $survivor, MergePreview $preview): MergePreviewData
    {
        [$survivorData, $absorbedData] = $this->observations([$survivor, $absorbed]);

        return new MergePreviewData(
            $survivorData,
            $absorbedData,
            array_map(self::field(...), $preview->fields),
            array_map(self::move(...), $preview->moves),
            array_map(static fn (array $p): ProposedMoveData => new ProposedMoveData($p['code'], $p['author']->username, $p['author']->kind), $preview->proposed),
        );
    }

    /** @param list<MergeMove> $moves */
    public function merged(ObservationMerge $merge, Observation $absorbed, Observation $survivor, array $moves, Principal $viewer): MergeData
    {
        $duplicate = $this->relationships([$merge->duplicateOf], $viewer)[0];

        return new MergeData($merge->id, $absorbed->code, $this->observation($survivor), $duplicate, array_map(self::move(...), $moves));
    }

    /**
     * @param  iterable<ObservationMerge>  $merges
     * @return list<MergeRecordData>
     */
    public function mergeRecords(iterable $merges): array
    {
        $items = (new Collection([...$merges]))->load(['survivor', 'absorbed', 'duplicateOf', 'author', 'reverser']);

        return array_values($items->map(static fn (ObservationMerge $m): MergeRecordData => new MergeRecordData(
            $m->id,
            $m->survivor->code,
            $m->absorbed->code,
            $m->duplicateOf->code,
            $m->author->username,
            $m->created_at->toIso8601String(),
            $m->reversed_at !== null,
            $m->reverser?->username,
            $m->reversed_at?->toIso8601String(),
        ))->all());
    }

    private static function field(FieldComparison $row): MergeFieldData
    {
        return new MergeFieldData($row->field, self::show($row->survivor), self::show($row->absorbed), $row->state);
    }

    /** @param string|int|list<string>|null $value */
    private static function show(string|int|array|null $value): ?string
    {
        return is_array($value) ? implode(', ', $value) : ($value === null ? null : (string) $value);
    }

    private static function move(MergeMove $move): MergeMoveData
    {
        return new MergeMoveData(
            $move->name,
            $move->label,
            $move->count,
            array_map(static fn (array $c): MergeCollisionData => new MergeCollisionData($c['absorbed'], $c['survivor']), $move->collisions),
        );
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, int>
     */
    private function relationshipCounts(array $ids): array
    {
        $counts = [];
        foreach (['source_id', 'target_id'] as $column) {
            $rows = DB::table('relationships')->whereIn($column, $ids)->whereNull('deleted_at')
                ->groupBy($column)->selectRaw("{$column} as id, count(*) as n")->get();
            foreach ($rows as $row) {
                $id = is_string($row->id) ? $row->id : '';
                $counts[$id] = ($counts[$id] ?? 0) + (is_numeric($row->n) ? (int) $row->n : 0);
            }
        }

        return $counts;
    }
}
