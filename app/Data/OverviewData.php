<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class OverviewData extends Data
{
    /**
     * @param  list<AttentionItemData>  $attention
     * @param  list<ActivityData>  $activity  newest first
     * @param  list<MemberData>  $members
     * @param  list<AgentTokenData>  $agents  active tokens only
     * @param  list<FindingData>  $key_findings  accepted and Supported, highest confidence first
     */
    public function __construct(
        public ?string $lead,
        public OverviewStatsData $stats,
        #[DataCollectionOf(AttentionItemData::class)]
        public array $attention,
        #[DataCollectionOf(ActivityData::class)]
        public array $activity,
        #[DataCollectionOf(MemberData::class)]
        public array $members,
        #[DataCollectionOf(AgentTokenData::class)]
        public array $agents,
        #[DataCollectionOf(FindingData::class)]
        public array $key_findings,
        public OverviewStoryData $story,
    ) {}
}
