<?php

declare(strict_types=1);

namespace App\Records;

use App\Data\RecordRowData;
use App\Evidence\Evidence;
use App\Filters\Fields;
use App\Filters\FilterException;
use App\Filters\FilterField;
use App\Filters\FilterRegistry;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Observations\ObservationFilters;
use App\Observations\Relationship;
use App\Observations\Verdict;
use App\ReferenceData\LinkSource;
use App\ReferenceData\ReferenceLink;
use App\ReferenceData\ReferenceLinks;
use App\Tags\TagFilters;
use App\Tags\Taggable;
use App\Tags\Tags;
use App\Timeline\ClockSkew;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Every record of an Incident as one list: a UNION ALL of a common projection from each type's table, filtered with
 * the shared grammar (`App\Filters`) and then hydrated for the page only.
 */
final class Listing
{
    public function __construct(private readonly Tags $tags) {}

    public static function registry(): FilterRegistry
    {
        return new FilterRegistry([
            self::types(),
            Fields::enum('review', ReviewState::class, 'records.review_state'),
            Fields::enum('state', ReviewState::class, 'records.review_state'),
            ObservationFilters::author('records.author_id'),
            ObservationFilters::import('records.id', 'records.incident_id', 'records.type'),
            Fields::ranked('tlp', Tlp::cases(), 'records.tlp'),
            Fields::ranked('pap', Pap::cases(), 'records.pap'),
            Fields::date('created', 'records.created_at'),
            Fields::date('updated', 'records.updated_at'),
            ...TagFilters::fields('records.id', 'records.incident_id', 'records.type', 'records.hidden'),
        ], ['records.code', 'records.title']);
    }

    /**
     * @return array{rows: list<RecordRowData>, total: int}
     *
     * @throws ValidationException on a bad filter
     */
    public function page(Incident $incident, Principal $viewer, string $filter, int $limit, int $offset): array
    {
        $query = RecordRow::query()->fromSub($this->union($incident, $viewer), 'records');
        try {
            self::registry()->apply($query, $filter);
        } catch (FilterException $e) {
            throw $e->toValidation();
        }
        $total = (clone $query)->count();
        $rows = $query->orderByDesc('records.created_at')->orderBy('records.code')->limit($limit)->offset($offset)->get();

        return ['rows' => $this->hydrate($incident, array_values($rows->all())), 'total' => $total];
    }

    /**
     * Records carrying a Tag whose name contains the text (already a LIKE pattern), for search.
     *
     * @return list<RecordRowData>
     */
    public function taggedLike(Incident $incident, Principal $viewer, string $like, int $limit): array
    {
        $query = RecordRow::query()->fromSub($this->union($incident, $viewer), 'records')
            ->where('records.hidden', false)
            ->whereExists(DB::table('tag_uses')
                ->join('tags', 'tags.id', '=', 'tag_uses.tag_id')
                ->whereNull('tag_uses.deleted_at')->whereNull('tags.deleted_at')
                ->whereColumn('tag_uses.taggable_id', 'records.id')
                ->whereColumn('tag_uses.taggable_type', 'records.type')
                ->where(static fn (QueryBuilder $w) => $w->whereNull('tags.incident_id')->orWhereColumn('tags.incident_id', 'records.incident_id'))
                ->whereLike('tags.name', $like));

        return $this->hydrate($incident, array_values($query->orderBy('records.code')->limit($limit)->get()->all()));
    }

    private static function types(): FilterField
    {
        return new FilterField(
            'type',
            static function (string $v): ?array {
                $found = [];
                foreach (explode(',', strtolower($v)) as $name) {
                    $case = Taggable::tryFrom(trim($name));
                    if ($case === null) {
                        return null;
                    }
                    $found[] = $case->value;
                }

                return $found;
            },
            static function (Builder $q, mixed $c, mixed $values): void {
                assert(is_array($values));
                $q->whereIn('records.type', $values);
            },
            values: array_map(static fn (Taggable $t): string => $t->value, Taggable::cases()),
            hint: 'finding,event',
        );
    }

    private function union(Incident $incident, Principal $viewer): QueryBuilder
    {
        $union = null;
        foreach (Taggable::cases() as $type) {
            $branch = $this->branch($type, $incident, $viewer);
            $union === null ? $union = $branch : $union->unionAll($branch);
        }

        return $union;
    }

    private function branch(Taggable $type, Incident $incident, Principal $viewer): QueryBuilder
    {
        $table = (new ($type->model()))->getTable();
        $effective = static fn (string $own, string $default): string => "coalesce({$table}.{$own}, (select incidents.{$default} from incidents where incidents.id = {$table}.incident_id))";
        [$title, $review, $hidden, $bindings] = match ($type) {
            Taggable::Event => ['description', 'review_state', 'false', []],
            Taggable::Observation => ['name', 'review_state', 'false', []],
            Taggable::Finding => ['statement', 'review_state', 'false', []],
            Taggable::Indicator, Taggable::CourseOfAction => ['name', 'review_state', 'false', []],
            Taggable::Relationship => ['type', 'review_state', 'false', []],
            Taggable::Verdict => ['verdict', 'review_state', 'false', []],
            Taggable::ReferenceLink => ['description', 'review_state', 'false', []],
            Taggable::ClockSkew => ['note', 'review_state', 'false', []],
            Taggable::Evidence => ['title', 'null::text', self::hiddenSql($table), [$viewer->id, $viewer->id]],
        };
        $titleSql = $type === Taggable::Evidence ? "case when {$hidden} then null else {$table}.title end" : "{$table}.{$title}::text";
        $reviewSql = $review === 'review_state' ? "{$table}.review_state::text" : $review;

        $columns =
                "? as type, {$table}.id, {$table}.incident_id, {$table}.code, {$titleSql} as title, {$reviewSql} as review_state, "
                .$effective('tlp', 'default_tlp').' as tlp, '.$effective('pap', 'default_pap')." as pap, {$table}.author_id, {$table}.created_at, {$table}.updated_at, {$hidden} as hidden";
        /** @var list<string> $params */
        $params = [$type->value, ...array_map(strval(...), $bindings)];
        $query = DB::table($table)
            ->where("{$table}.incident_id", $incident->id)
            ->whereNull("{$table}.deleted_at")
            ->selectRaw($columns, $params); // @phpstan-ignore argument.type (identifiers come from Taggable models only)
        if ($type === Taggable::Observation) {
            $query->whereNull('observations.merged_into_id');
        }

        return $query;
    }

    /** True for Restricted Evidence the viewer is not named on; the bound parameter is the viewer. */
    private static function hiddenSql(string $table): string
    {
        return "(exists (select 1 from evidence_named_members n where n.evidence_id = {$table}.id and n.deleted_at is null)"
            ." and not exists (select 1 from evidence_named_members n where n.evidence_id = {$table}.id and n.deleted_at is null and n.principal_id = ?))";
    }

    /**
     * @param  list<RecordRow>  $rows
     * @return list<RecordRowData>
     */
    private function hydrate(Incident $incident, array $rows): array
    {
        $idsByType = [];
        $hidden = [];
        foreach ($rows as $row) {
            $hidden[$row->text('id')] = $row->getAttribute('hidden') === true;
            $idsByType[$row->text('type')][] = $row->text('id');
        }
        /** @var array<string, Record> $models */
        $models = [];
        foreach ($idsByType as $type => $ids) {
            $class = Taggable::from($type)->model();
            foreach ($class::query()->whereIn('id', $ids)->get() as $model) {
                $models[$model->id] = $model;
            }
        }
        $visible = array_filter($models, static fn (Record $m, string $id): bool => ! $hidden[$id], ARRAY_FILTER_USE_BOTH);
        $tags = $this->tags->forRecords($visible);
        $links = ReferenceLinks::sources(array_filter($models, static fn (Record $m): bool => $m instanceof ReferenceLink));

        $out = [];
        foreach ($rows as $row) {
            $id = $row->text('id');
            $type = Taggable::from($row->text('type'));
            $code = $row->text('code');
            $model = $models[$id];
            [$title, $path] = $this->describe($type, $model, $code, $row, $links);
            $review = $row->getAttribute('review_state');
            $out[] = new RecordRowData(
                $type, $code, $title,
                is_string($review) ? ReviewState::from($review) : null,
                Tlp::from($row->text('tlp')),
                Pap::from($row->text('pap')),
                $tags[$id] ?? [],
                "/incidents/{$incident->code}/{$path}",
            );
        }

        return $out;
    }

    /**
     * Same path style as search: records without a page of their own open their Observation.
     *
     * @param  array<string, array{code: string, name: string}>  $links
     * @return array{string|null, string} title and path below the Incident
     */
    private function describe(Taggable $type, Record $model, string $code, RecordRow $row, array $links): array
    {
        $title = $row->getAttribute('title');
        $title = is_string($title) ? $title : null;

        if ($model instanceof Relationship) {
            $model->loadMissing(['source', 'target']);

            return ["{$model->type} {$model->source->code} to {$model->target->code}", "observations/{$model->source->code}"];
        }
        if ($model instanceof Verdict) {
            $model->loadMissing('observation');

            return ["{$model->verdict->value} {$model->observation->code}", "observations/{$model->observation->code}"];
        }
        if ($model instanceof ClockSkew) {
            $model->loadMissing('host');

            return ["{$model->host->code} {$model->label()}", "observations/{$model->host->code}"];
        }
        if ($model instanceof ReferenceLink) {
            $source = $links[$model->id];
            $dir = match ($model->source_type) {
                LinkSource::Observation => 'observations',
                LinkSource::Event => 'events',
                LinkSource::Finding => 'findings',
            };

            return [$title, "{$dir}/{$source['code']}"];
        }
        assert($type !== Taggable::Evidence || $model instanceof Evidence);

        return [$title, "{$type->segment()}/{$code}"];
    }
}
