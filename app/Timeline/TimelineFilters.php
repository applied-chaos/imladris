<?php

declare(strict_types=1);

namespace App\Timeline;

use App\Categories\CategorySubject;
use App\Citations\Citation;
use App\Citations\ClaimType;
use App\Filters\Comparator;
use App\Filters\Fields;
use App\Filters\FilterException;
use App\Filters\FilterField;
use App\Filters\FilterRegistry;
use App\Models\Principal;
use App\Observations\Kind;
use App\Records\ReviewState;
use App\ReferenceData\LinkSource;
use App\ReferenceData\LinkType;
use App\ReferenceData\ReferenceLink;
use App\ReferenceData\RefKind;
use App\Tags\Taggable;
use App\Tags\TagUse;
use App\Timeline\Rules\AwareTimestamp;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The Timeline's fields in the shared filter grammar (`App\Filters`), compiled to SQL over `events`. Times use the Clock
 * Skew rule of `Observations\SpecificFilters::seen()`: the accepted Skew of the lowest-coded linked Host that has one.
 */
final class TimelineFilters
{
    /** @var literal-string */
    private const string START = 'events.starts_at + make_interval(secs => coalesce(sk.offset_seconds, 0))';

    /** @var literal-string */
    private const string END = 'coalesce(events.ends_at, events.starts_at) + make_interval(secs => coalesce(sk.offset_seconds, 0))';

    private static ?FilterRegistry $registry = null;

    public static function registry(): FilterRegistry
    {
        return self::$registry ??= new FilterRegistry([
            self::codes('state', static fn (string $v): ?string => ReviewState::tryFrom(strtolower($v))?->value, 'events.review_state'),
            self::codes('kind', static fn (string $v): ?string => EventKind::tryFrom(strtolower($v))?->value, 'events.kind'),
            // IP Address codes come from `Timeline::assignedAddresses`, standing in for the Hosts they are assigned to.
            self::linked('host', '/^(HO|IP)-\d+$/', null),
            self::linked('account', '/^UA-\d+$/', Kind::UserAccount),
            self::linked('observation', '/^[A-Z]{2}-\d+$/', null),
            self::time('from', self::END, Comparator::Gte),
            self::time('to', self::START, Comparator::Lte),
            new FilterField('time', Fields::parseDay(...), static function (Builder $q, Comparator $c, mixed $day, mixed $upper): void {
                Fields::inDays($q, new Expression(self::START), $c, $day, $upper);
            }, Fields::DATE_COMPARATORS),
            self::like('threat_actor', static function (Builder $q, string $like): void {
                $q->whereExists(self::observations(null, Kind::ThreatActor)->whereRaw("lower(o.code || ' ' || o.name) like ?", [$like]));
            }),
            self::like('attack_pattern', static function (Builder $q, string $like): void {
                $q->whereExists(ReferenceLink::query()->toBase()->selectRaw('1')
                    ->join('reference_items as ri', 'ri.id', '=', 'reference_links.reference_id')
                    ->whereColumn('reference_links.source_id', 'events.id')->where('reference_links.source_type', LinkSource::Event->value)
                    ->where('reference_links.type', LinkType::Uses->value)->where('reference_links.review_state', '!=', ReviewState::Rejected->value)
                    ->where('ri.kind', RefKind::AttackPattern->value)
                    ->whereRaw('lower(coalesce(ri.external_id, ri.code)) like ?', [$like]));
            }),
            new FilterField('author', static fn (string $v): string => $v, static function (Builder $q, mixed $c, mixed $name): void {
                $q->whereIn('events.author_id', Principal::query()->select('id')->where('username', $name));
            }),
            self::yesNo('cited', static function (Builder $q, bool $yes): void {
                $yes ? $q->whereExists(self::cited()) : $q->whereNotExists(self::cited())->where('events.kind', '!=', EventKind::IncidentStatus->value);
            }),
            self::codes('tag', static fn (string $v): string => $v, null, static function (Builder $q, array $names): void {
                $q->whereExists(self::tagged()->whereIn('t.name', $names));
            }),
            new FilterField('category', static fn (string $v): string => $v, static function (Builder $q, mixed $c, mixed $name): void {
                $q->whereIn('events.category_id', DB::table('categories')->select('id')
                    ->where('subject', CategorySubject::Event->value)->where('name', $name)->whereNull('deleted_at'));
            }),
            // Null reads as `unknown` (Actor side) and `none` (Basis), so a negated term keeps the rows with none.
            self::codes('actor', static fn (string $v): ?string => ActorSide::tryFrom(strtolower($v))?->value, null, static function (Builder $q, array $sides): void {
                $q->whereIn(new Expression("coalesce(events.actor_side, 'unknown')"), $sides);
            }),
            self::codes('basis', static fn (string $v): ?string => strtolower($v) === 'none' ? 'none' : EventBasis::tryFrom(strtolower($v))?->value, null, static function (Builder $q, array $bases): void {
                $q->whereIn(new Expression("coalesce(events.basis, 'none')"), $bases);
            }),
            Fields::integer('confidence', 'events.confidence'),
            self::linked('source', '/^[A-Z]{2}-\d+$/', null, EventLinkRole::Source),
            self::linked('target', '/^[A-Z]{2}-\d+$/', null, EventLinkRole::Target),
            self::yesNo('facts', static function (Builder $q, bool $yes): void {
                $facts = "coalesce(events.basis, '') = ? and events.review_state = ?";
                $values = [EventBasis::Measured->value, ReviewState::Accepted->value];
                $yes ? $q->whereRaw($facts, $values) : $q->whereRaw("not ({$facts})", $values);
            }),
            self::yesNo('highlighted', static function (Builder $q, bool $yes): void {
                $yes ? $q->whereExists(self::tagged()->whereNotNull('t.color')) : $q->whereNotExists(self::tagged()->whereNotNull('t.color'));
            }),
        ], ["(events.code || ' ' || events.title || ' ' || events.description)"]);
    }

    /**
     * Applies a grammar string to a query of `events`, joining the Clock Skew it needs, and orders it by skewed time then code.
     *
     * @param  Builder<Event>  $q
     *
     * @throws FilterException
     */
    public static function apply(Builder $q, string $filter): void
    {
        $skews = DB::table('clock_skews')->selectRaw('distinct on (skew_links.event_id) skew_links.event_id, clock_skews.offset_seconds')
            ->join('observations as skewed', 'skewed.id', '=', 'clock_skews.host_id')
            ->join('event_links as skew_links', 'skew_links.observation_id', '=', 'skewed.id')
            ->whereNull('skew_links.deleted_at')->whereNull('clock_skews.deleted_at')
            ->where('clock_skews.review_state', ReviewState::Accepted->value)
            ->orderBy('skew_links.event_id')->orderByRaw('skewed.code collate "C"');
        $q->leftJoinSub($skews, 'sk', 'sk.event_id', '=', 'events.id');
        self::registry()->apply($q, $filter);
        $q->orderByRaw(self::START)->orderByRaw('events.code collate "C"');
    }

    /**
     * A comma list of values, each parsed by `$one`; compiled to `whereIn $column` unless `$compile` is given.
     *
     * @param  \Closure(string): ?string  $one
     * @param  (\Closure(Builder<covariant \Illuminate\Database\Eloquent\Model>, list<string>): void)|null  $compile
     */
    private static function codes(string $name, \Closure $one, ?string $column, ?\Closure $compile = null): FilterField
    {
        return new FilterField(
            $name,
            static function (string $v) use ($one): ?array {
                $out = [];
                foreach (explode(',', $v) as $item) {
                    $parsed = $one(trim($item));
                    if ($parsed === null || $parsed === '') {
                        return null;
                    }
                    $out[] = $parsed;
                }

                return $out;
            },
            static function (Builder $q, mixed $c, mixed $values) use ($column, $compile): void {
                assert(is_array($values));
                $names = array_values(array_map(static fn (mixed $v): string => is_string($v) ? $v : '', $values));
                $compile !== null ? $compile($q, $names) : $q->whereIn((string) $column, $names);
            },
        );
    }

    private static function linked(string $name, string $pattern, ?Kind $kind, ?EventLinkRole $role = null): FilterField
    {
        return self::codes($name, static fn (string $v): ?string => preg_match($pattern, strtoupper($v)) === 1 ? strtoupper($v) : null, null, static function (Builder $q, array $codes) use ($kind, $role): void {
            $links = self::observations($codes, $kind);
            $role === null || $links->where('el.role', $role->value);
            $q->whereExists($links);
        });
    }

    /** @param literal-string $expression */
    private static function time(string $name, string $expression, Comparator $comparator): FilterField
    {
        return new FilterField(
            $name,
            static function (string $v): ?CarbonImmutable {
                try {
                    return preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})$/i', $v) === 1 ? AwareTimestamp::read($v) : null;
                } catch (Throwable) {
                    return null;
                }
            },
            static function (Builder $q, mixed $c, mixed $at) use ($expression, $comparator): void {
                assert($at instanceof CarbonImmutable);
                $q->where(new Expression($expression), $comparator === Comparator::Gte ? '>=' : '<=', $at->format('Y-m-d H:i:s'));
            },
        );
    }

    /** @param \Closure(Builder<covariant \Illuminate\Database\Eloquent\Model>, string): void $compile */
    private static function like(string $name, \Closure $compile): FilterField
    {
        return new FilterField(
            $name,
            static fn (string $v): string => $v,
            static function (Builder $q, mixed $c, mixed $needle) use ($compile): void {
                assert(is_string($needle));
                $compile($q, '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($needle)).'%');
            },
        );
    }

    /** @param \Closure(Builder<covariant \Illuminate\Database\Eloquent\Model>, bool): void $compile */
    private static function yesNo(string $name, \Closure $compile): FilterField
    {
        return new FilterField(
            $name,
            static fn (string $v): ?bool => match (strtolower($v)) {
                'yes' => true,
                'no' => false,
                default => null,
            },
            static function (Builder $q, mixed $c, mixed $yes) use ($compile): void {
                assert(is_bool($yes));
                $compile($q, $yes);
            },
        );
    }

    /** @param list<string>|null $codes */
    private static function observations(?array $codes, ?Kind $kind): QueryBuilder
    {
        $q = DB::table('event_links as el')->selectRaw('1')
            ->join('observations as o', 'o.id', '=', 'el.observation_id')
            ->whereColumn('el.event_id', 'events.id')->whereNull('el.deleted_at');
        $codes === null || $q->whereIn('o.code', $codes);
        $kind === null || $q->where('o.kind', $kind->value);

        return $q;
    }

    private static function cited(): QueryBuilder
    {
        return Citation::query()->toBase()->selectRaw('1')->whereColumn('citations.claim_id', 'events.id')->where('citations.claim_type', ClaimType::Event->value);
    }

    private static function tagged(): QueryBuilder
    {
        return TagUse::query()->toBase()->selectRaw('1')->join('tags as t', 't.id', '=', 'tag_uses.tag_id')
            ->whereColumn('tag_uses.taggable_id', 'events.id')->where('tag_uses.taggable_type', Taggable::Event->value)
            ->whereNull('t.deleted_at');
    }
}
