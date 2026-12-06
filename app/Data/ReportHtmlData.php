<?php

declare(strict_types=1);

namespace App\Data;

use App\Text\Markdown;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Sanitised HTML for the markdown text of a stored Report, rendered at read time (the snapshot stays raw). */
#[TypeScript]
final class ReportHtmlData extends Data
{
    /**
     * @param  list<ReportStatementHtmlData>  $statements  Findings and Events, by code
     */
    public function __construct(
        public string $summary_html,
        #[DataCollectionOf(ReportStatementHtmlData::class)]
        public array $statements,
    ) {}

    public static function of(ReportContentData $content): self
    {
        $statements = [];
        foreach ([...$content->findings, ...$content->timeline] as $s) {
            $statements[] = new ReportStatementHtmlData($s->code, Markdown::toHtml($s->detail));
        }

        return new self(Markdown::toHtml($content->summary), $statements);
    }
}
