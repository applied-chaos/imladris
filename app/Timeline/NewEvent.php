<?php

declare(strict_types=1);

namespace App\Timeline;

use App\Citations\NewCitation;
use App\Timeline\Rules\AwareTimestamp;
use Carbon\CarbonImmutable;

/** An Event as submitted; times are already UTC. */
final readonly class NewEvent
{
    /**
     * @param  list<string>  $observations  codes
     * @param  list<string>  $threatActors  Threat Actor codes
     * @param  list<string>  $attackPatterns  Reference Data codes or ATT&CK ids
     * @param  list<string>  $software  Malware and Tool Reference Data codes or ATT&CK ids
     * @param  list<NewCitation>  $citations
     * @param  list<string>  $sources  Observation codes linked as the source
     * @param  list<string>  $targets  Observation codes linked as the target
     */
    public function __construct(
        public string $description,
        public CarbonImmutable $time,
        public ?CarbonImmutable $endTime = null,
        public EventKind $kind = EventKind::Other,
        public Precision $precision = Precision::Second,
        public string $originalTimestamp = '',
        public string $sourceZone = 'UTC',
        public array $observations = [],
        public array $threatActors = [],
        public array $attackPatterns = [],
        public array $software = [],
        public array $citations = [],
        public ?string $category = null,
        public string $title = '',
        public ?ActorSide $actorSide = null,
        public ?EventBasis $basis = null,
        public ?int $confidence = null,
        public array $sources = [],
        public array $targets = [],
    ) {}

    /** @param array<mixed> $input validated */
    public static function fromInput(array $input): self
    {
        $string = static fn (string $key, string $default = ''): string => is_string($input[$key] ?? null) ? $input[$key] : $default;
        $end = $input['end_time'] ?? null;
        $citations = is_array($input['citations'] ?? null) ? $input['citations'] : [];

        return new self(
            $string('description'),
            AwareTimestamp::read($string('time')),
            is_string($end) && $end !== '' ? AwareTimestamp::read($end) : null,
            EventKind::from($string('kind', EventKind::Other->value)),
            Precision::from($string('precision', Precision::Second->value)),
            $string('original_timestamp'),
            $string('source_zone', 'UTC'),
            self::codes($input['observations'] ?? []),
            self::codes($input['threat_actors'] ?? []),
            self::codes($input['attack_patterns'] ?? []),
            self::codes($input['software'] ?? []),
            array_values(array_map(static fn (mixed $c): NewCitation => NewCitation::fromInput(is_array($c) ? $c : []), $citations)),
            is_string($input['category'] ?? null) ? $input['category'] : null,
            $string('title'),
            is_string($input['actor_side'] ?? null) ? ActorSide::from($input['actor_side']) : null,
            is_string($input['basis'] ?? null) ? EventBasis::from($input['basis']) : null,
            is_numeric($input['confidence'] ?? null) ? (int) $input['confidence'] : null,
            self::codes($input['sources'] ?? []),
            self::codes($input['targets'] ?? []),
        );
    }

    /** @return list<string> */
    public static function codes(mixed $value): array
    {
        return is_array($value) ? array_values(array_unique(array_filter($value, is_string(...)))) : [];
    }
}
