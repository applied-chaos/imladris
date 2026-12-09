<?php

declare(strict_types=1);

namespace App\Actions;

use Carbon\CarbonImmutable;

/** What a request says an Action is: the same content as `ActionPayload`, but its targets and supporting Observations are still references (`ENT-1`, `OBS-3`) to resolve. */
final readonly class ActionContent
{
    /**
     * @param  list<string>  $targetReferences
     * @param  list<string>  $observationReferences
     */
    public function __construct(
        public string $summary,
        public string $actor,
        public ActionPurpose $purpose,
        public ActionStatus $status,
        public ?string $outcome,
        public ?CarbonImmutable $earliest,
        public ?CarbonImmutable $latest,
        public ?string $sourceTimestamp,
        public array $targetReferences,
        public array $observationReferences,
    ) {}
}
