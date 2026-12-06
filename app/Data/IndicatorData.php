<?php

declare(strict_types=1);

namespace App\Data;

use App\Findings\Support\SupportState;
use App\Indicators\IndicatorType;
use App\Indicators\PatternType;
use App\Indicators\Tactic;
use App\Models\PrincipalKind;
use App\OpenApi\StringList;
use App\Records\Pap;
use App\Records\ReviewState;
use App\Records\Tlp;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** An Indicator: detection content resting on Citations (ADR 0033). */
#[TypeScript]
final class IndicatorData extends Data
{
    /**
     * @param  string  $pattern  canonical form for `stix`, as given for the other types
     * @param  string  $valid_from  UTC
     * @param  string|null  $valid_until  UTC; an Indicator past it is `expired` and still exported with its window
     * @param  list<IndicatorType>  $indicator_types
     * @param  list<Tactic>  $kill_chain_phases
     * @param  list<IndicatorLinkData>  $links
     * @param  SupportState  $support  an Indicator needs Support to be accepted or exported
     * @param  list<TagData>  $tags
     */
    public function __construct(
        public string $code,
        public string $name,
        public string $description,
        public string $description_html,
        public PatternType $pattern_type,
        public string $pattern,
        public ?string $pattern_version,
        public string $valid_from,
        public ?string $valid_until,
        public bool $expired,
        #[StringList, LiteralTypeScriptType('App.Indicators.IndicatorType[]')]
        public array $indicator_types,
        #[StringList, LiteralTypeScriptType('App.Indicators.Tactic[]')]
        public array $kill_chain_phases,
        #[DataCollectionOf(IndicatorLinkData::class)]
        public array $links,
        public ?int $confidence,
        public ReviewState $review_state,
        public SupportState $support,
        public int $citation_count,
        public string $author,
        public PrincipalKind $author_kind,
        public string $recorded_at,
        public string $updated_at,
        public int $version,
        public Tlp $tlp,
        public Pap $pap,
        public bool $tlp_inherited,
        public bool $pap_inherited,
        #[DataCollectionOf(TagData::class)]
        public array $tags,
    ) {}
}
