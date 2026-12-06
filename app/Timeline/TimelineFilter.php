<?php

declare(strict_types=1);

namespace App\Timeline;

use App\Records\ReviewState;
use App\Timeline\Rules\AwareTimestamp;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Validation\Rule;

/** What the Timeline is narrowed by. Times are compared after Clock Skew, in UTC. */
final readonly class TimelineFilter
{
    /**
     * @param  list<ReviewState>  $reviewStates
     * @param  list<string>  $hosts  Host codes
     * @param  bool  $hostIps  with Hosts set, also match Events linked to an IP Address `assigned-to` one of them
     * @param  list<string>  $userAccounts  User Account codes
     * @param  list<string>  $observations  linked to any of these Observation codes
     * @param  list<EventKind>  $kinds  any of these
     */
    public function __construct(
        public array $reviewStates = [],
        public array $hosts = [],
        public array $userAccounts = [],
        public array $observations = [],
        public ?CarbonImmutable $from = null,
        public ?CarbonImmutable $to = null,
        public array $kinds = [],
        public string $text = '',
        public string $threatActor = '',
        public string $attackPattern = '',
        public string $author = '',
        public CitationFilter $citations = CitationFilter::All,
        public bool $hostIps = true,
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
            "{$prefix}kind" => ['nullable', self::kindRule(...)],
            "{$prefix}kind.*" => [Rule::enum(EventKind::class)],
            "{$prefix}text" => ['nullable', 'string', 'max:200'],
            "{$prefix}threat_actor" => ['nullable', 'string', 'max:200'],
            "{$prefix}attack_pattern" => ['nullable', 'string', 'max:200'],
            "{$prefix}author" => ['nullable', 'string', 'max:200'],
            "{$prefix}citations" => ['nullable', Rule::enum(CitationFilter::class)],
            "{$prefix}include_host_ips" => ['nullable', 'boolean'],
        ];
    }

    /** A single `kind` is what filters saved before Kind became multi-select hold; it reads as a list of one. */
    private static function kindRule(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && EventKind::tryFrom($value) === null && $value !== '') {
            $fail("The {$attribute} is not a valid Event kind.");
        } elseif (! is_string($value) && ! is_array($value)) {
            $fail("The {$attribute} must be a kind or a list of kinds.");
        }
    }

    /** @param array<mixed> $input validated, in the shape of `toArray()` */
    public static function fromInput(array $input): self
    {
        $strings = static fn (mixed $v): array => is_array($v) ? array_values(array_filter($v, is_string(...))) : [];
        $string = static fn (mixed $v): string => is_string($v) ? $v : '';
        $time = static fn (mixed $v): ?CarbonImmutable => is_string($v) && $v !== '' ? AwareTimestamp::read($v) : null;
        $kind = $input['kind'] ?? [];
        $kinds = array_map(EventKind::from(...), array_values(array_unique($strings(is_string($kind) ? [$kind] : $kind))));
        $citations = $input['citations'] ?? null;
        $hostIps = filter_var($input['include_host_ips'] ?? true, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true;

        return new self(
            array_map(ReviewState::from(...), $strings($input['review_state'] ?? [])),
            $strings($input['host'] ?? []),
            $strings($input['user_account'] ?? []),
            $strings($input['observation'] ?? []),
            $time($input['time_from'] ?? null),
            $time($input['time_to'] ?? null),
            $kinds,
            $string($input['text'] ?? ''),
            $string($input['threat_actor'] ?? ''),
            $string($input['attack_pattern'] ?? ''),
            $string($input['author'] ?? ''),
            is_string($citations) && $citations !== '' ? CitationFilter::from($citations) : CitationFilter::All,
            $hostIps,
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
            'kind' => array_map(static fn (EventKind $k): string => $k->value, $this->kinds),
            'text' => $this->text,
            'threat_actor' => $this->threatActor,
            'attack_pattern' => $this->attackPattern,
            'author' => $this->author,
            'citations' => $this->citations->value,
            'include_host_ips' => $this->hostIps,
        ];
    }

    /** The same filter with one facet cleared, for counting what each of its options would match. */
    public function without(string $facet): self
    {
        $input = $this->toArray();
        $input['time_from'] = $this->from?->toIso8601ZuluString();
        $input[$facet] = match ($facet) {
            'review_state', 'host', 'kind', 'user_account', 'observation' => [],
            'citations' => CitationFilter::All->value,
            default => '',
        };

        return self::fromInput($input);
    }

    /** One line saying what narrowed the Timeline, for exports. */
    public function describe(): string
    {
        $parts = array_filter([
            $this->reviewStates === [] ? '' : 'Review State '.implode(', ', array_map(static fn (ReviewState $s): string => $s->value, $this->reviewStates)),
            $this->hosts === [] ? '' : 'Host '.implode(', ', $this->hosts).($this->hostIps ? ' (with IP Addresses assigned to them)' : ' (direct links only)'),
            $this->userAccounts === [] ? '' : 'User Account '.implode(', ', $this->userAccounts),
            $this->observations === [] ? '' : 'Observation '.implode(', ', $this->observations),
            $this->from === null ? '' : 'from '.$this->from->format('Y-m-d H:i'),
            $this->to === null ? '' : 'to '.$this->to->format('Y-m-d H:i'),
            $this->kinds === [] ? '' : 'kind '.implode(', ', array_map(static fn (EventKind $k): string => $k->value, $this->kinds)),
            $this->text === '' ? '' : "text {$this->text}",
            $this->threatActor === '' ? '' : "Threat Actor {$this->threatActor}",
            $this->attackPattern === '' ? '' : "Attack Pattern {$this->attackPattern}",
            $this->author === '' ? '' : "Author {$this->author}",
            $this->citations === CitationFilter::All ? '' : "Citations {$this->citations->value}",
        ]);

        return $parts === [] ? 'none' : implode(', ', $parts);
    }
}
