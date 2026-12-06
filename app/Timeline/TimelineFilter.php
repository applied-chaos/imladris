<?php

declare(strict_types=1);

namespace App\Timeline;

use App\Categories\CategorySubject;
use App\Citations\Citation;
use App\Citations\ClaimType;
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
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\Expression as Expr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** What the Timeline is narrowed by. Times are compared after Clock Skew, in UTC. */
final readonly class TimelineFilter
{
    /**
     * @param  list<ReviewState>  $reviewStates
     * @param  list<string>  $hosts  Host codes
     * @param  list<string>  $userAccounts  User Account codes
     * @param  list<string>  $observations  linked to any of these Observation codes
     * @param  list<string>  $tags  carrying any of these Tag names
     * @param  bool  $highlighted  carrying a coloured Tag
     */
    public function __construct(
        public array $reviewStates = [],
        public array $hosts = [],
        public array $userAccounts = [],
        public array $observations = [],
        public ?CarbonImmutable $from = null,
        public ?CarbonImmutable $to = null,
        public ?EventKind $kind = null,
        public string $text = '',
        public string $threatActor = '',
        public string $attackPattern = '',
        public string $author = '',
        public CitationFilter $citations = CitationFilter::All,
        public array $tags = [],
        public string $category = '',
        public bool $highlighted = false,
    ) {}

    /** @return array<string, array<int, mixed>> */
    public static function rules(string $prefix = ''): array
    {
        return [
            "{$prefix}review_state" => ['sometimes', 'array'],
            "{$prefix}review_state.*" => [Rule::enum(ReviewState::class)],
            "{$prefix}host" => ['sometimes', 'array'],
            "{$prefix}host.*" => ['string', 'regex:/^HO-\d+$/'],
            "{$prefix}user_account" => ['sometimes', 'array'],
            "{$prefix}user_account.*" => ['string', 'regex:/^UA-\d+$/'],
            "{$prefix}observation" => ['sometimes', 'array'],
            "{$prefix}observation.*" => ['string', 'regex:/^[A-Z]{2}-\d+$/'],
            "{$prefix}time_from" => ['nullable', new AwareTimestamp],
            "{$prefix}time_to" => ['nullable', new AwareTimestamp],
            "{$prefix}kind" => ['nullable', Rule::enum(EventKind::class)],
            "{$prefix}text" => ['nullable', 'string', 'max:200'],
            "{$prefix}threat_actor" => ['nullable', 'string', 'max:200'],
            "{$prefix}attack_pattern" => ['nullable', 'string', 'max:200'],
            "{$prefix}author" => ['nullable', 'string', 'max:200'],
            "{$prefix}citations" => ['nullable', Rule::enum(CitationFilter::class)],
            "{$prefix}tag" => ['sometimes', 'array'],
            "{$prefix}tag.*" => ['string', 'max:50'],
            "{$prefix}category" => ['nullable', 'string', 'max:50'],
            "{$prefix}highlighted" => ['nullable', 'boolean'],
        ];
    }

    /** @param array<mixed> $input validated, in the shape of `toArray()` */
    public static function fromInput(array $input): self
    {
        $strings = static fn (mixed $v): array => is_array($v) ? array_values(array_filter($v, is_string(...))) : [];
        $string = static fn (mixed $v): string => is_string($v) ? $v : '';
        $time = static fn (mixed $v): ?CarbonImmutable => is_string($v) && $v !== '' ? AwareTimestamp::read($v) : null;
        $kind = $input['kind'] ?? null;
        $citations = $input['citations'] ?? null;

        return new self(
            array_map(ReviewState::from(...), $strings($input['review_state'] ?? [])),
            $strings($input['host'] ?? []),
            $strings($input['user_account'] ?? []),
            $strings($input['observation'] ?? []),
            $time($input['time_from'] ?? null),
            $time($input['time_to'] ?? null),
            is_string($kind) && $kind !== '' ? EventKind::from($kind) : null,
            $string($input['text'] ?? ''),
            $string($input['threat_actor'] ?? ''),
            $string($input['attack_pattern'] ?? ''),
            $string($input['author'] ?? ''),
            is_string($citations) && $citations !== '' ? CitationFilter::from($citations) : CitationFilter::All,
            $strings($input['tag'] ?? []),
            $string($input['category'] ?? ''),
            filter_var($input['highlighted'] ?? false, FILTER_VALIDATE_BOOLEAN),
        );
    }

    /** @return array<string, mixed> JSON-able, what a saved filter and an export store */
    public function toArray(): array
    {
        return [
            'review_state' => array_map(static fn (ReviewState $s): string => $s->value, $this->reviewStates),
            'host' => $this->hosts,
            'user_account' => $this->userAccounts,
            'observation' => $this->observations,
            'time_from' => $this->from?->toIso8601ZuluString(),
            'time_to' => $this->to?->toIso8601ZuluString(),
            'kind' => $this->kind?->value,
            'text' => $this->text,
            'threat_actor' => $this->threatActor,
            'attack_pattern' => $this->attackPattern,
            'author' => $this->author,
            'citations' => $this->citations->value,
            'tag' => $this->tags,
            'category' => $this->category,
            'highlighted' => $this->highlighted,
        ];
    }

    /** One line saying what narrowed the Timeline, for exports. */
    public function describe(): string
    {
        $parts = array_filter([
            $this->reviewStates === [] ? '' : 'Review State '.implode(', ', array_map(static fn (ReviewState $s): string => $s->value, $this->reviewStates)),
            $this->hosts === [] ? '' : 'Host '.implode(', ', $this->hosts),
            $this->userAccounts === [] ? '' : 'User Account '.implode(', ', $this->userAccounts),
            $this->observations === [] ? '' : 'Observation '.implode(', ', $this->observations),
            $this->from === null ? '' : 'from '.$this->from->format('Y-m-d H:i'),
            $this->to === null ? '' : 'to '.$this->to->format('Y-m-d H:i'),
            $this->kind === null ? '' : 'kind '.$this->kind->value,
            $this->text === '' ? '' : "text {$this->text}",
            $this->threatActor === '' ? '' : "Threat Actor {$this->threatActor}",
            $this->attackPattern === '' ? '' : "Attack Pattern {$this->attackPattern}",
            $this->author === '' ? '' : "Author {$this->author}",
            $this->citations === CitationFilter::All ? '' : "Citations {$this->citations->value}",
            $this->tags === [] ? '' : 'Tag '.implode(', ', $this->tags),
            $this->category === '' ? '' : "Category {$this->category}",
            $this->highlighted ? 'highlighted only' : '',
        ]);

        return $parts === [] ? 'none' : implode(', ', $parts);
    }

    /**
     * Narrows an `events` query in SQL. Times use the Clock Skew rule of `Observations\SpecificFilters::seen()`: the
     * accepted Skew of the lowest-coded linked Host that has one. Orders by skewed time, then code.
     *
     * @param  Builder<Event>  $q  selects from `events`
     */
    public function apply(Builder $q): void
    {
        $skews = DB::table('clock_skews')->selectRaw('distinct on (skew_links.event_id) skew_links.event_id, clock_skews.offset_seconds')
            ->join('observations as skewed', 'skewed.id', '=', 'clock_skews.host_id')
            ->join('event_links as skew_links', 'skew_links.observation_id', '=', 'skewed.id')
            ->whereNull('skew_links.deleted_at')->whereNull('clock_skews.deleted_at')
            ->where('clock_skews.review_state', ReviewState::Accepted->value)
            ->orderBy('skew_links.event_id')->orderByRaw('skewed.code collate "C"');
        $q->leftJoinSub($skews, 'sk', 'sk.event_id', '=', 'events.id');

        $this->reviewStates === [] || $q->whereIn('events.review_state', array_map(static fn (ReviewState $s): string => $s->value, $this->reviewStates));
        $this->hosts === [] || $q->whereExists(self::linked($this->hosts, Kind::Host));
        $this->userAccounts === [] || $q->whereExists(self::linked($this->userAccounts, Kind::UserAccount));
        $this->observations === [] || $q->whereExists(self::linked($this->observations));
        $this->from === null || $q->where(self::shifted('coalesce(events.ends_at, events.starts_at)'), '>=', $this->from->utc()->format('Y-m-d H:i:s'));
        $this->to === null || $q->where(self::shifted('events.starts_at'), '<=', $this->to->utc()->format('Y-m-d H:i:s'));
        $this->kind === null || $q->where('events.kind', $this->kind->value);
        $this->text === '' || $q->whereRaw("lower(events.code || ' ' || events.description) like ?", [self::like($this->text)]);
        $this->threatActor === '' || $q->whereExists(self::linked(null, Kind::ThreatActor)
            ->whereRaw("lower(o.code || ' ' || o.name) like ?", [self::like($this->threatActor)]));
        $this->attackPattern === '' || $q->whereExists(ReferenceLink::query()->toBase()->selectRaw('1')
            ->join('reference_items as ri', 'ri.id', '=', 'reference_links.reference_id')
            ->whereColumn('reference_links.source_id', 'events.id')->where('reference_links.source_type', LinkSource::Event->value)
            ->where('reference_links.type', LinkType::Uses->value)->where('reference_links.review_state', '!=', ReviewState::Rejected->value)
            ->whereNull('reference_links.deleted_at')->where('ri.kind', RefKind::AttackPattern->value)
            ->whereRaw('lower(coalesce(ri.external_id, ri.code)) like ?', [self::like($this->attackPattern)]));
        $this->author === '' || $q->whereIn('events.author_id', Principal::query()->select('id')->where('username', $this->author));
        match ($this->citations) {
            CitationFilter::All => null,
            CitationFilter::Cites => $q->whereExists(self::cited()),
            CitationFilter::Without => $q->whereNotExists(self::cited())->where('events.kind', '!=', EventKind::IncidentStatus->value),
        };
        $this->tags === [] || $q->whereExists(self::tagged()->whereIn('t.name', $this->tags));
        $this->category === '' || $q->whereIn('events.category_id', DB::table('categories')->select('id')->where('subject', CategorySubject::Event->value)->where('name', $this->category)->whereNull('deleted_at'));
        ! $this->highlighted || $q->whereExists(self::tagged()->whereNotNull('t.color'));

        $q->orderByRaw('events.starts_at + make_interval(secs => coalesce(sk.offset_seconds, 0))')->orderByRaw('events.code collate "C"');
    }

    /** @param  literal-string  $column  this class's own SQL, never input */
    private static function shifted(string $column): Expression
    {
        return new Expr("{$column} + make_interval(secs => coalesce(sk.offset_seconds, 0))");
    }

    /** @param  list<string>|null  $codes */
    private static function linked(?array $codes, ?Kind $kind = null): QueryBuilder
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

    private static function like(string $needle): string
    {
        return '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($needle)).'%';
    }
}
