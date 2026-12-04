<?php

declare(strict_types=1);

namespace App\Data;

use App\OpenApi\StringList;
use App\Records\Tlp;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What the Timeline export page renders on first load. */
#[TypeScript]
final class TimelineExportPageData extends Data
{
    /**
     * @param  list<TimelineExportData>  $exports
     * @param  list<string>  $columns  the columns the Timeline view was showing
     * @param  int  $total  Events in the Incident
     * @param  int  $matched  Events the filter matches
     */
    public function __construct(
        public TimelineFilterData $filter,
        public int $total,
        public int $matched,
        public Tlp $default_ceiling,
        #[StringList, LiteralTypeScriptType('string[]')]
        public array $columns,
        #[DataCollectionOf(TimelineExportData::class)]
        public array $exports,
    ) {}
}
