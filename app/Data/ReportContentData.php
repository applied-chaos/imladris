<?php

declare(strict_types=1);

namespace App\Data;

use App\Incidents\IncidentStatus;
use App\Records\Tlp;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Everything a Report says, fixed when it was generated. */
#[TypeScript]
final class ReportContentData extends Data
{
    /**
     * @param  Tlp  $banner  the strictest marking of anything included
     * @param  Tlp  $ceiling  the Export Ceiling the Report was generated with
     * @param  list<ReportStatementData>  $findings
     * @param  list<ReportStatementData>  $timeline
     * @param  list<ReportActionData>  $actions_taken  accepted, Supported `done` Courses of Action
     * @param  list<ReportActionData>  $outstanding_actions  accepted `planned` and `in_progress` ones
     * @param  list<ReportIndicatorData>  $indicators  accepted, Supported Indicators within the ceiling (appendix)
     * @param  list<ReportFootnoteData>  $footnotes
     * @param  list<int>  $summary_footnotes  the summary rests on the Findings included, so it carries their footnotes
     */
    public function __construct(
        public string $incident_code,
        public string $incident_title,
        public IncidentStatus $incident_status,
        public string $summary,
        public Tlp $banner,
        public Tlp $ceiling,
        #[DataCollectionOf(ReportStatementData::class)]
        public array $findings,
        #[DataCollectionOf(ReportStatementData::class)]
        public array $timeline,
        public ReportOmittedData $omitted,
        #[DataCollectionOf(ReportFootnoteData::class)]
        public array $footnotes,
        public array $summary_footnotes = [],
        #[DataCollectionOf(ReportActionData::class)]
        public array $actions_taken = [],
        #[DataCollectionOf(ReportActionData::class)]
        public array $outstanding_actions = [],
        #[DataCollectionOf(ReportIndicatorData::class)]
        public array $indicators = [],
        public ?ReportSelectionData $selection = null,
    ) {}

    /** The line the rendered Report prints about what the Lead left out (ADR 0037). */
    public function selectionNote(): string
    {
        $count = $this->omitted->excluded_by_selection;
        $events = $this->selection === null ? '' : " Events: {$this->selection->events_mode->value}.";

        return "Left out by the Lead's selection: {$count}.{$events}";
    }
}
