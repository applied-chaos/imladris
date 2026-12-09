<?php

declare(strict_types=1);

namespace App\Data;

use App\Reports\PublishedReport;
use App\Reports\PublishedReports;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class PublishedReportSummaryData extends Data
{
    public function __construct(
        public string $id,
        public string $reference,
        public string $as_of,
        public string $published_by,
        public string $published_at,
        public string $digest,
        public int $conclusions,
        public int $limitations,
    ) {}

    /** The summary of a Published Report with `author` loaded. */
    public static function fromReport(PublishedReport $r): self
    {
        $content = PublishedReports::decode($r);

        return new self($r->id, $r->reference, $r->as_of->toIso8601ZuluString('microsecond'), $r->author->username, $r->published_at->toIso8601String(), $r->digest, count($content->conclusions), count($content->limitations));
    }
}
