<?php

declare(strict_types=1);

namespace App\Data;

use App\OpenApi\StringList;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The New and Edit Course of Action form. `detail` is null for a new action; `prefill` is a target chosen on the page that linked here. */
#[TypeScript]
final class ActionFormPageData extends Data
{
    /** @param list<string> $owners usernames of the people who are members of the Incident */
    public function __construct(
        public ?CourseOfActionDetailData $detail,
        #[StringList, LiteralTypeScriptType('string[]')]
        public array $owners,
        public ?ActionTargetData $prefill,
        public bool $agent,
    ) {}
}
