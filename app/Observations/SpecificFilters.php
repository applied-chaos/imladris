<?php

declare(strict_types=1);

namespace App\Observations;

use App\Filters\Comparator;
use App\Filters\Fields;
use App\Filters\FilterField;
use App\Records\ReviewState;
use App\ReferenceData\RefKind;
use App\Timeline\Event;
use App\Timeline\EventLink;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

final class SpecificFilters
{
    private const string CODE = '/^[A-Za-z]{2}-\d{3,}$/';

    /** @return list<FilterField> */
    public static function all(): array
    {
        return [
            self::kinds(),
            self::attr(),
            self::ip(),
            self::verdict(),
            self::related(),
            self::on(),
            self::seen(),
            self::merged(),
            self::cve(),
            self::cvss(),
            self::kev(),
        ];
    }

    private static function kinds(): FilterField
    {
        return new FilterField(
            'kind',
            static function (string $v): ?array {
                $kinds = [];
                foreach (explode(',', $v) as $part) {
                    $kind = Kind::tryFrom(strtolower($part));
                    if ($kind === null) {
                        return null;
                    }
                    $kinds[] = $kind->value;
                }

                return $kinds;
            },
            static function (Builder $q, Comparator $c, mixed $kinds): void {
                assert(is_array($kinds));
                $q->whereIn('observations.kind', $kinds);
            },
            values: array_map(static fn (Kind $k): string => $k->value, Kind::cases()),
            hint: 'host,ip_address',
        );
    }

    private static function attr(): FilterField
    {
        return new FilterField(
            'attr',
            static function (string $v): ?array {
                if (preg_match('/^([a-z_][a-z0-9_]*)([=~])(.+)$/s', $v, $m) !== 1) {
                    return null;
                }

                return [$m[1], $m[2], $m[3]];
            },
            static function (Builder $q, Comparator $c, mixed $parsed): void {
                assert(is_array($parsed));
                [$name, $op, $value] = $parsed;
                $match = $op === '='
                    ? 'lower(%s) = lower(?)'
                    : 'strpos(lower(%s), lower(?)) > 0';
                $scalar = sprintf($match, 'observations.details ->> ?::text');
                $element = sprintf($match, 'e.value');
                $q->whereRaw(
                    "case when jsonb_typeof(observations.details -> ?::text) = 'array'
                        then exists (select 1 from jsonb_array_elements_text(observations.details -> ?::text) as e(value) where {$element})
                        else coalesce({$scalar}, false) end",
                    [$name, $name, $value, $name, $value],
                );
            },
            hint: 'NAME=VALUE or NAME~VALUE',
        );
    }

    private static function ip(): FilterField
    {
        return new FilterField(
            'ip',
            static function (string $v): ?string {
                $parts = explode('/', $v);
                if (count($parts) > 2 || filter_var($parts[0], FILTER_VALIDATE_IP) === false) {
                    return null;
                }
                $max = str_contains($parts[0], ':') ? 128 : 32;
                if (count($parts) === 1) {
                    return "{$parts[0]}/{$max}";
                }

                return preg_match('/^\d{1,3}$/', $parts[1]) === 1 && (int) $parts[1] <= $max ? $v : null;
            },
            static function (Builder $q, Comparator $c, mixed $cidr): void {
                // The CASE keeps the cast from running on rows that are not IP Observations.
                $q->whereRaw(
                    "coalesce(case when observations.kind = 'ip_address' and observations.details ->> 'address' ~ '^[0-9a-fA-F:.]+$'
                        then (observations.details ->> 'address')::inet <<= ?::inet end, false)",
                    [$cidr],
                );
            },
            hint: '192.0.2.0/24',
        );
    }

    private static function verdict(): FilterField
    {
        return new FilterField(
            'verdict',
            static fn (string $v): VerdictValue|string|null => strtolower($v) === 'none' ? 'none' : VerdictValue::tryFrom(strtolower($v)),
            static function (Builder $q, Comparator $c, mixed $value): void {
                $judged = Verdict::query()->select('observation_id')->where('review_state', '!=', ReviewState::Rejected->value)
                    ->when($value instanceof VerdictValue, static fn (Builder $v) => $v->where('verdict', $value instanceof VerdictValue ? $value->value : ''));
                $value === 'none' ? $q->whereNotIn('observations.id', $judged) : $q->whereIn('observations.id', $judged);
            },
            values: [...array_map(static fn (VerdictValue $v): string => $v->value, VerdictValue::cases()), 'none'],
        );
    }

    private static function related(): FilterField
    {
        return new FilterField(
            'related',
            static function (string $v): ?array {
                $parts = explode('/', $v, 2);
                $code = $parts[0];
                $type = $parts[1] ?? null;
                if (preg_match(self::CODE, $code) !== 1) {
                    return null;
                }
                $kind = $type === null ? null : RelationshipType::tryFrom(strtolower($type));
                if ($type !== null && $kind === null) {
                    return null;
                }

                return [strtoupper($code), $kind];
            },
            static function (Builder $q, Comparator $c, mixed $parsed): void {
                assert(is_array($parsed));
                [$code, $type] = $parsed;
                $other = static fn (): QueryBuilder => DB::table('observations as other')->select('other.id')
                    ->where('other.code', $code)->whereColumn('other.incident_id', 'relationships.incident_id');
                $q->whereExists(Relationship::query()->selectRaw('1')
                    ->when($type instanceof RelationshipType, static fn (Builder $r) => $r->where('relationships.type', $type instanceof RelationshipType ? $type->value : ''))
                    ->where(static fn (Builder $r) => $r
                        ->where(static fn (Builder $a) => $a->whereColumn('relationships.source_id', 'observations.id')->whereIn('relationships.target_id', $other()))
                        ->orWhere(static fn (Builder $b) => $b->whereColumn('relationships.target_id', 'observations.id')->whereIn('relationships.source_id', $other())))->toBase());
            },
            hint: 'HO-001 or HO-001/uses',
        );
    }

    private static function on(): FilterField
    {
        return new FilterField(
            'on',
            static fn (string $v): ?string => preg_match(self::CODE, $v) === 1 ? strtoupper($v) : null,
            static function (Builder $q, Comparator $c, mixed $code): void {
                $q->whereIn('observations.host_id', DB::table('observations as host')->select('host.id')
                    ->where('host.code', $code)->where('host.kind', Kind::Host->value)
                    ->whereColumn('host.incident_id', 'observations.incident_id'));
            },
            hint: 'HO-001',
        );
    }

    private static function seen(): FilterField
    {
        return new FilterField(
            'seen',
            Fields::parseDay(...),
            static function (Builder $q, Comparator $c, mixed $day, mixed $upper): void {
                $skews = DB::table('clock_skews')->selectRaw('distinct on (skew_links.event_id) skew_links.event_id, clock_skews.offset_seconds')
                    ->join('observations as skewed', 'skewed.id', '=', 'clock_skews.host_id')
                    ->join('event_links as skew_links', 'skew_links.observation_id', '=', 'skewed.id')
                    ->whereNull('skew_links.deleted_at')->whereNull('clock_skews.deleted_at')
                    ->where('clock_skews.review_state', ReviewState::Accepted->value)
                    ->orderBy('skew_links.event_id')->orderByRaw('skewed.code collate "C"');
                $events = Event::query()->select('events.id')->leftJoinSub($skews, 'sk', 'sk.event_id', '=', 'events.id');
                Fields::inDays($events, new Expression('events.starts_at + make_interval(secs => coalesce(sk.offset_seconds, 0))'), $c, $day, $upper);
                $q->whereIn('observations.id', EventLink::query()->select('event_links.observation_id')->whereIn('event_links.event_id', $events));
            },
            Fields::DATE_COMPARATORS,
            hint: Fields::DAY_HINT,
        );
    }

    private static function merged(): FilterField
    {
        return new FilterField(
            'merged',
            static fn (string $v): ?string => in_array(strtolower($v), ['include', 'only', 'no'], true) ? strtolower($v) : null,
            static function (Builder $q, Comparator $c, mixed $mode): void {
                match ($mode) {
                    'only' => $q->whereNotNull('observations.merged_into_id'),
                    'no' => $q->whereNull('observations.merged_into_id'),
                    default => $q->whereRaw('true'),
                };
            },
            values: ['include', 'only', 'no'],
        );
    }

    private static function cve(): FilterField
    {
        return new FilterField(
            'cve',
            static fn (string $v): ?string => preg_match('/^CVE-\d{4}-\d{4,}$/i', $v) === 1 ? strtoupper($v) : null,
            static function (Builder $q, Comparator $c, mixed $cve): void {
                $q->where('observations.kind', Kind::Exposure->value)->whereRaw("upper(observations.details ->> 'vulnerability') = ?", [$cve]);
            },
            hint: 'CVE-2024-1234',
        );
    }

    private static function cvss(): FilterField
    {
        return new FilterField(
            'cvss',
            static fn (string $v): ?float => is_numeric($v) ? (float) $v : null,
            static function (Builder $q, Comparator $c, mixed $score, mixed $upper): void {
                assert(is_float($score));
                $q->whereIn('observations.id', self::withVulnerability(static function (QueryBuilder $i) use ($c, $score, $upper): void {
                    $column = "(reference_items.details ->> 'cvss_score')::numeric";
                    match ($c) {
                        Comparator::Gte => $i->whereRaw("{$column} >= ?", [$score]),
                        Comparator::Gt => $i->whereRaw("{$column} > ?", [$score]),
                        Comparator::Lte => $i->whereRaw("{$column} <= ?", [$score]),
                        Comparator::Lt => $i->whereRaw("{$column} < ?", [$score]),
                        Comparator::Range => $i->whereRaw("{$column} between ? and ?", [$score, $upper]),
                        Comparator::Eq => $i->whereRaw("{$column} = ?", [$score]),
                    };
                }));
            },
            [Comparator::Gte, Comparator::Lte, Comparator::Gt, Comparator::Lt, Comparator::Range],
            hint: '>=7 or 4..6.9',
        );
    }

    private static function kev(): FilterField
    {
        return new FilterField(
            'kev',
            static fn (string $v): ?bool => match (strtolower($v)) {
                'yes', 'true' => true,
                'no', 'false' => false,
                default => null,
            },
            static function (Builder $q, Comparator $c, mixed $wanted): void {
                $listed = self::withVulnerability(static function (QueryBuilder $i): void {
                    $i->whereRaw("coalesce(reference_items.details -> 'external_references' @> ?::jsonb, false)", ['[{"source":"cisa-kev"}]']);
                });
                $q->where('observations.kind', Kind::Exposure->value);
                $wanted === true ? $q->whereIn('observations.id', $listed) : $q->whereNotIn('observations.id', $listed);
            },
            values: Fields::YES_NO,
        );
    }

    /** @param  Closure(QueryBuilder): void  $where */
    private static function withVulnerability(Closure $where): QueryBuilder
    {
        $query = DB::table('observations as exposures')->select('exposures.id')
            ->where('exposures.kind', Kind::Exposure->value)
            ->join('reference_items', static fn (JoinClause $j) => $j->whereRaw("lower(reference_items.external_id) = lower(exposures.details ->> 'vulnerability')")
                ->where('reference_items.kind', RefKind::Vulnerability->value)->whereNull('reference_items.deleted_at'));
        $where($query);

        return $query;
    }

    /** True unless the filter has a `merged` term, in which case that term decides which Merge tombstones show. */
    public static function hidesMerged(string $filter): bool
    {
        return preg_match('/(?:^|\s)-?merged:/i', $filter) !== 1;
    }
}
