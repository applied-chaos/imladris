<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\PrincipalKind;
use App\OpenApi\StringList;
use App\Records\Pap;
use App\Records\ReviewState;
use App\Records\Tlp;
use App\Tags\TagColour;
use App\Timeline\ActorSide;
use App\Timeline\EventBasis;
use App\Timeline\EventKind;
use App\Timeline\Precision;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** An Event with Clock Skew applied. Times are UTC. */
#[TypeScript]
final class EventData extends Data
{
    /**
     * @param  string  $time  Skew applied
     * @param  string  $recorded_time  as the source clock recorded it, no Skew
     * @param  list<string>  $other_skew_hosts  other linked Hosts with a Clock Skew; the lowest Host code's Skew is applied
     * @param  list<ObservationRefData>  $hosts
     * @param  list<ObservationRefData>  $user_accounts
     * @param  ActorSide|null  $actor_side  who acted; null reads as unknown
     * @param  int|null  $confidence  0 to 100
     * @param  list<ObservationRefData>  $observations  every linked Observation, whatever its role
     * @param  list<ObservationRefData>  $sources  linked as the source
     * @param  list<ObservationRefData>  $targets  linked as the target
     * @param  list<string>  $threat_actors  codes
     * @param  list<string>  $attack_patterns  ATT&CK ids of the Attack Patterns it uses (links not rejected)
     * @param  list<string>  $software  ATT&CK ids (else codes) of the Malware and Tools it uses (links not rejected)
     * @param  bool  $uncited  no Evidence cited
     * @param  list<TagData>  $tags  by name
     * @param  TagColour|null  $highlight  the colour of the first coloured Tag in Tag order, the Timeline stripe
     */
    public function __construct(
        public string $code,
        public EventKind $kind,
        public ?ActorSide $actor_side,
        public ?EventBasis $basis,
        public ?int $confidence,
        public string $title,
        public string $description,
        public string $description_html,
        public string $time,
        public ?string $end_time,
        public string $recorded_time,
        public Precision $precision,
        public string $original_timestamp,
        public string $source_zone,
        public ?SkewData $skew,
        #[StringList, LiteralTypeScriptType('string[]')]
        public array $other_skew_hosts,
        #[DataCollectionOf(ObservationRefData::class)]
        public array $hosts,
        #[DataCollectionOf(ObservationRefData::class)]
        public array $user_accounts,
        #[DataCollectionOf(ObservationRefData::class)]
        public array $observations,
        #[DataCollectionOf(ObservationRefData::class)]
        public array $sources,
        #[DataCollectionOf(ObservationRefData::class)]
        public array $targets,
        #[StringList, LiteralTypeScriptType('string[]')]
        public array $threat_actors,
        #[StringList, LiteralTypeScriptType('string[]')]
        public array $attack_patterns,
        #[StringList, LiteralTypeScriptType('string[]')]
        public array $software,
        public string $author,
        public PrincipalKind $author_kind,
        public string $recorded_at,
        public int $citation_count,
        public bool $uncited,
        public ReviewState $review_state,
        public int $version,
        public Tlp $tlp,
        public Pap $pap,
        public bool $tlp_inherited,
        public bool $pap_inherited,
        #[DataCollectionOf(TagData::class)]
        public array $tags,
        public ?string $category,
        public bool $category_retired,
        public ?TagColour $highlight,
    ) {}
}
