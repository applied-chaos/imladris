<?php

declare(strict_types=1);

namespace App\Search;

use App\Actions\CourseOfAction;
use App\Data\ReachData;
use App\Data\SearchHitData;
use App\Data\SearchResultsData;
use App\Data\TagData;
use App\Evidence\Evidence;
use App\Evidence\EvidenceAccess;
use App\Findings\Finding;
use App\Imports\Import;
use App\Incidents\Incident;
use App\Indicators\Indicator;
use App\Models\Principal;
use App\Observations\Observation;
use App\Observations\Reach;
use App\Observations\Relationship;
use App\Observations\Verdict;
use App\Records\Listing;
use App\Records\ReviewState;
use App\ReferenceData\LinkSource;
use App\ReferenceData\ReferenceLink;
use App\ReferenceData\ReferenceLinks;
use App\Timeline\ClockSkew;
use App\Timeline\Event;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Incident-scoped search over Observations and the claims and Evidence that hang off them. */
final class IncidentSearch
{
    public function __construct(private readonly Listing $listing) {}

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

        $reach = Reach::of($incident, [ReviewState::Accepted]);
        foreach ($this->matching(Observation::query()->live(), $incident, ['code', 'name', 'natural_key'], $like)->get() as $o) {
            $reached = array_values(array_unique(array_map(static fn (ReachData $r): string => $r->host, array_filter($reach, static fn (ReachData $r): bool => $r->exposure === $o->code))));
            $title = $reached === [] ? $o->name : "{$o->name} (reaches ".implode(', ', $reached).')';
            $add(HitKind::Observation, $o->code, $title, "observations/{$o->code}");
        }
        foreach ($this->matching(Relationship::query()->with('source'), $incident, ['code', 'type'], $like)->get() as $r) {
            $add(HitKind::Relationship, $r->code, $r->type, "observations/{$r->source->code}");
        }
        foreach ($this->matching(Finding::query(), $incident, ['code', 'statement'], $like)->get() as $f) {
            $add(HitKind::Finding, $f->code, $f->statement, "findings/{$f->code}");
        }
        foreach ($this->matching(Event::query(), $incident, ['code', 'title', 'description'], $like)->get() as $e) {
            $add(HitKind::Event, $e->code, $e->title, "events/{$e->code}");
        }
        foreach ($this->matching(Verdict::query()->with('observation'), $incident, ['code'], $like)->get() as $v) {
            $add(HitKind::Verdict, $v->code, $v->verdict->value, "observations/{$v->observation->code}");
        }
        $links = $this->matching(ReferenceLink::query()->with('reference'), $incident, ['code', 'description'], $like, static fn (Builder $w) => $w
            ->orWhereHas('reference', static fn (Builder $r) => $r->whereLike('name', $like)->orWhereLike('external_id', $like)->orWhereLike('code', $like)))->get();
        $linkSources = ReferenceLinks::sources($links);
        foreach ($links as $l) {
            $source = $linkSources[$l->id];
            $path = match ($l->source_type) {
                LinkSource::Observation => 'observations',
                LinkSource::Event => 'events',
                LinkSource::Finding => 'findings',
            };
            $add(HitKind::ReferenceLink, $l->code, "{$source['name']} {$l->type->value} {$l->reference->name}", "{$path}/{$source['code']}");
        }
        foreach ($this->matching(ClockSkew::query()->with('host'), $incident, ['code', 'note'], $like)->get() as $k) {
            $add(HitKind::ClockSkew, $k->code, "{$k->host->name} {$k->label()}", "observations/{$k->host->code}");
        }
        foreach ($this->matching(Indicator::query(), $incident, ['code', 'name', 'pattern'], $like)->get() as $i) {
            $add(HitKind::Indicator, $i->code, $i->name, "indicators/{$i->code}");
        }
        foreach ($this->matching(CourseOfAction::query(), $incident, ['code', 'name'], $like)->get() as $a) {
            $add(HitKind::Action, $a->code, $a->name, "actions/{$a->code}");
        }
        foreach ($this->listing->taggedLike($incident, $viewer, $like, self::PER_KIND) as $row) {
            $matching = array_map(static fn (TagData $t): string => $t->name, array_filter($row->tags, static fn (TagData $t): bool => str_contains($t->name, $needle)));
            $title = trim(($row->title ?? '').' [tag: '.implode(', ', $matching).']');
            $hits[] = new SearchHitData(HitKind::Tag, $row->code, $title, $row->path);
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
     * @param  (Closure(Builder<TModel>): mixed)|null  $also  further alternatives inside the same match group
     * @return Builder<TModel>
     */
    private function matching(Builder $query, Incident $incident, array $columns, string $like, ?Closure $also = null): Builder
    {
        return $query->where('incident_id', $incident->id)
            ->where(static function (Builder $w) use ($columns, $like, $also): void {
                foreach ($columns as $column) {
                    $w->orWhereLike($column, $like);
                }
                if ($also !== null) {
                    $also($w);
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
