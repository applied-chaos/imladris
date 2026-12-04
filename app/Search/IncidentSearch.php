<?php

declare(strict_types=1);

namespace App\Search;

use App\Data\SearchHitData;
use App\Data\SearchResultsData;
use App\Evidence\Evidence;
use App\Evidence\EvidenceAccess;
use App\Findings\Finding;
use App\Imports\Import;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Observations\Observation;
use App\Observations\Relationship;
use App\Observations\Verdict;
use App\Timeline\Event;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Incident-scoped search over Observations and the claims and Evidence that hang off them. */
final class IncidentSearch
{
    private const PER_KIND = 8;

    public function search(Incident $incident, Principal $viewer, string $q): SearchResultsData
    {
        $needle = mb_strtolower(trim($q));
        if ($needle === '') {
            return new SearchResultsData([]);
        }
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $needle).'%';
        $base = "/incidents/{$incident->code}";

        $hits = [];
        $add = static function (HitKind $kind, string $code, ?string $title, string $path) use (&$hits, $base): void {
            $hits[] = new SearchHitData($kind, $code, $title, "{$base}/{$path}");
        };

        foreach ($this->matching(Observation::query()->live(), $incident, ['code', 'name', 'natural_key'], $like)->get() as $o) {
            $add(HitKind::Observation, $o->code, $o->name, "observations/{$o->code}");
        }
        foreach ($this->matching(Relationship::query()->with('source'), $incident, ['code', 'type'], $like)->get() as $r) {
            $add(HitKind::Relationship, $r->code, $r->type, "observations/{$r->source->code}");
        }
        foreach ($this->matching(Finding::query(), $incident, ['code', 'statement'], $like)->get() as $f) {
            $add(HitKind::Finding, $f->code, $f->statement, "findings/{$f->code}");
        }
        foreach ($this->matching(Event::query(), $incident, ['code', 'description'], $like)->get() as $e) {
            $add(HitKind::Event, $e->code, $e->description, "events/{$e->code}");
        }
        foreach ($this->matching(Verdict::query()->with('observation'), $incident, ['code'], $like)->get() as $v) {
            $add(HitKind::Verdict, $v->code, $v->verdict->value, "observations/{$v->observation->code}");
        }
        foreach ($this->evidence($incident, $viewer, $needle, $like) as [$code, $title]) {
            $add(HitKind::Evidence, $code, $title, "evidence/{$code}");
        }

        foreach ($this->matching(Import::query(), $incident, ['code', 'source'], $like)->get() as $i) {
            $add(HitKind::Import, $i->code, $i->source, "imports/{$i->code}");
        }

        return new SearchResultsData($hits);
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $columns
     * @return Builder<TModel>
     */
    private function matching(Builder $query, Incident $incident, array $columns, string $like): Builder
    {
        return $query->where('incident_id', $incident->id)
            ->where(static function (Builder $w) use ($columns, $like): void {
                foreach ($columns as $column) {
                    $w->orWhereLike($column, $like);
                }
            })
            ->orderBy('code')->limit(self::PER_KIND);
    }

    /**
     * Restricted Evidence the viewer is not named on answers to its code only, so a title or hash prefix cannot confirm its content.
     *
     * @return list<array{string, string|null}> code and title, title null when withheld
     */
    private function evidence(Incident $incident, Principal $viewer, string $needle, string $like): array
    {
        $candidates = Evidence::query()->where('incident_id', $incident->id)
            ->where(static fn (Builder $w) => $w->whereRaw('lower(code) like ?', [$like])
                ->orWhereRaw('lower(title) like ?', [$like])
                ->orWhereRaw("sha256 like ? escape '\\'", [mb_substr($like, 1)]))
            ->orderBy('code')->get();
        $hidden = EvidenceAccess::hiddenFrom($viewer, array_values(array_map(static fn (Evidence $e): string => $e->id, $candidates->all())));

        $out = [];
        foreach ($candidates as $item) {
            if (in_array($item->id, $hidden, true)) {
                if (! str_contains(mb_strtolower($item->code), $needle)) {
                    continue;
                }
                $out[] = [$item->code, null];
            } else {
                $out[] = [$item->code, $item->title];
            }
            if (count($out) === self::PER_KIND) {
                break;
            }
        }

        return $out;
    }
}
