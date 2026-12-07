<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\PrincipalKind;
use App\OpenApi\StringList;
use App\Records\Pap;
use App\Records\ReviewState;
use App\Records\Tlp;
use App\Timeline\ActorSide;
use App\Timeline\EventBasis;
use App\Timeline\EventKind;
use App\Timeline\Precision;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** An Event with its Citations and the Findings that cite it; its own fields are repeated flat so a Timeline row and a detail read alike. */
#[TypeScript]
final class EventDetailData extends Data
{
    /**
     * @param  list<string>  $other_skew_hosts
     * @param  list<ObservationRefData>  $hosts
     * @param  list<ObservationRefData>  $user_accounts
     * @param  list<ObservationRefData>  $observations
     * @param  list<ObservationRefData>  $sources
     * @param  list<ObservationRefData>  $targets
     * @param  list<string>  $threat_actors
     * @param  list<string>  $attack_patterns
     * @param  list<AttackPatternRefData>  $attack_pattern_names  the same Attack Patterns with their names
     * @param  list<string>  $software
     * @param  list<CitationData>  $citations  oldest first
     * @param  list<string>  $cited_by  codes of the Findings citing this Event
     * @param  list<TagData>  $tags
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
        #[DataCollectionOf(AttackPatternRefData::class)]
        public array $attack_pattern_names,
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
        #[DataCollectionOf(CitationData::class)]
        public array $citations,
        #[StringList, LiteralTypeScriptType('string[]')]
        public array $cited_by,
        #[DataCollectionOf(TagData::class)]
        public array $tags,
        public ?string $category,
        public bool $category_retired,
    ) {}

    /**
     * @param  list<CitationData>  $citations
     * @param  list<string>  $citedBy
     * @param  list<AttackPatternRefData>  $attackPatternNames
     */
    public static function fromEvent(EventData $e, array $citations, array $citedBy, array $attackPatternNames): self
    {
        return new self(
            $e->code, $e->kind, $e->actor_side, $e->basis, $e->confidence, $e->title, $e->description, $e->description_html, $e->time, $e->end_time, $e->recorded_time, $e->precision, $e->original_timestamp,
            $e->source_zone, $e->skew, $e->other_skew_hosts, $e->hosts, $e->user_accounts, $e->observations, $e->sources, $e->targets, $e->threat_actors, $e->attack_patterns, $attackPatternNames, $e->software,
            $e->author, $e->author_kind, $e->recorded_at, $e->citation_count, $e->uncited, $e->review_state, $e->version, $e->tlp, $e->pap, $e->tlp_inherited, $e->pap_inherited,
            $citations, $citedBy, $e->tags, $e->category, $e->category_retired,
        );
    }
}
