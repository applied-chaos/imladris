<?php

declare(strict_types=1);

namespace App\Indicators;

use App\Citations\NewCitation;
use App\Timeline\Rules\AwareTimestamp;
use Carbon\CarbonImmutable;

final readonly class NewIndicator
{
    /**
     * @param  list<IndicatorType>  $indicatorTypes
     * @param  list<Tactic>  $killChainPhases
     * @param  list<NewIndicatorLink>  $links
     * @param  list<NewCitation>  $citations
     */
    public function __construct(
        public string $name,
        public PatternType $patternType,
        public string $pattern,
        public string $description = '',
        public ?string $patternVersion = null,
        public ?CarbonImmutable $validFrom = null,
        public ?CarbonImmutable $validUntil = null,
        public array $indicatorTypes = [],
        public array $killChainPhases = [],
        public ?int $confidence = null,
        public array $links = [],
        public array $citations = [],
    ) {}

    /** @param array<mixed> $input validated */
    public static function fromInput(array $input): self
    {
        $string = static fn (string $key): string => is_string($input[$key] ?? null) ? $input[$key] : '';
        $time = static fn (string $key): ?CarbonImmutable => is_string($input[$key] ?? null) && $input[$key] !== '' ? AwareTimestamp::read($input[$key]) : null;
        $citations = is_array($input['citations'] ?? null) ? $input['citations'] : [];
        $version = $string('pattern_version');

        return new self(
            $string('name'),
            PatternType::from($string('pattern_type')),
            $string('pattern'),
            $string('description'),
            $version !== '' ? $version : null,
            $time('valid_from'),
            $time('valid_until'),
            self::typesOf($input['indicator_types'] ?? []),
            self::phasesOf($input['kill_chain_phases'] ?? []),
            isset($input['confidence']) && is_int($input['confidence']) ? $input['confidence'] : null,
            self::linksOf(is_array($input['links'] ?? null) ? $input['links'] : []),
            array_values(array_map(static fn (mixed $c): NewCitation => NewCitation::fromInput(is_array($c) ? $c : []), $citations)),
        );
    }

    /** @return list<IndicatorType> */
    public static function typesOf(mixed $values): array
    {
        $values = is_array($values) ? $values : [];

        return array_values(array_unique(array_filter(array_map(static fn (mixed $v): ?IndicatorType => is_string($v) ? IndicatorType::tryFrom($v) : null, $values)), SORT_REGULAR));
    }

    /** @return list<Tactic> */
    public static function phasesOf(mixed $values): array
    {
        $values = is_array($values) ? $values : [];

        return array_values(array_unique(array_filter(array_map(static fn (mixed $v): ?Tactic => is_string($v) ? Tactic::tryFrom($v) : null, $values)), SORT_REGULAR));
    }

    /**
     * @param  array<mixed>  $links
     * @return list<NewIndicatorLink>
     */
    public static function linksOf(array $links): array
    {
        return array_values(array_map(static fn (mixed $l): NewIndicatorLink => NewIndicatorLink::fromInput(is_array($l) ? $l : []), $links));
    }
}
