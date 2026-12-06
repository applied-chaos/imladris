<?php

declare(strict_types=1);

namespace App\Data;

use App\Incidents\IncidentStatus;
use App\Records\Tlp;
use App\Reports\Selection\EventsLayout;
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

    /**
     * The Timeline as the layout stored with the Report prints it: one group with no heading (table), or one per Category
     * in name order with uncategorised Events last, each chronological.
     *
     * @return list<array{heading: string|null, events: list<ReportStatementData>}>
     */
    public function eventGroups(): array
    {
        if ($this->selection?->events_layout !== EventsLayout::Grouped) {
            return [['heading' => null, 'events' => $this->timeline]];
        }
        $byCategory = [];
        foreach ($this->timeline as $event) {
            $byCategory[$event->category ?? ''][] = $event;
        }
        uksort($byCategory, static fn (string|int $a, string|int $b): int => ($a === '') <=> ($b === '') ?: strcmp((string) $a, (string) $b));

        return array_map(static fn (string|int $name, array $events): array => ['heading' => $name === '' ? 'No category' : (string) $name, 'events' => $events], array_keys($byCategory), array_values($byCategory));
    }

    public function selectionNote(): string
    {
        $count = $this->omitted->excluded_by_selection;
        $events = $this->selection === null ? '' : " Events: {$this->selection->events_mode->value}, {$this->selection->events_layout->value} layout.";

        return "Left out by the Lead's selection: {$count}.{$events}";
    }
}
