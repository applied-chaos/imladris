<?php

declare(strict_types=1);

namespace App\Data;

use App\Actions\ActionStatus;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A Course of Action in a Report: done ones carry footnotes, outstanding ones assert nothing happened and carry none. */
#[TypeScript]
final class ReportActionData extends Data
{
    /**
     * @param  list<ActionTargetData>  $targets  Observations above the Export Ceiling are left out
     * @param  list<int>  $footnotes  numbers into the Report's footnotes; empty for outstanding actions
     */
    public function __construct(
        public string $code,
        public string $name,
        public string $description,
        public ActionStatus $status,
        #[DataCollectionOf(ActionTargetData::class)]
        public array $targets,
        public ?string $owner,
        public ?string $due,
        public ?string $done_at,
        public ?int $confidence,
        public array $footnotes,
    ) {}
}
