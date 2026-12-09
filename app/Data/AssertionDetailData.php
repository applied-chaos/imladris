<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Props of one Assertion's page: the Assertion as of `as_of` (null means now), and every Revision, newest first, so the page can
 * show the history and offer each as an as-of view.
 */
#[TypeScript]
final class AssertionDetailData extends Data
{
    /** @param list<AssertionRevisionData> $revisions */
    public function __construct(
        public IncidentData $incident,
        public AssertionData $assertion,
        #[DataCollectionOf(AssertionRevisionData::class)]
        public array $revisions,
        public ?string $as_of,
    ) {}
}
