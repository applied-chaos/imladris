<?php

declare(strict_types=1);

namespace App\Reports;

use App\Data\AssertionEntityData;
use App\Data\ReportConclusionData;
use App\Data\ReportData;
use App\Data\ReportLimitationData;

/** Renders a `ReportData` as Markdown: pure and ordered as the data is, so the same report gives the same text. */
final class ReportMarkdown
{
    public static function render(ReportData $report): string
    {
        $c = $report->counts;
        $lines = [
            "# Incident report: {$report->incident->reference} ".self::inline($report->incident->title),
            '',
            "As of {$report->as_of}.",
            '',
            "Assertions: {$c->accepted} accepted, {$c->disputed} disputed, {$c->proposed} unreviewed, {$c->refuted} refuted, {$c->superseded} superseded, {$c->withdrawn} withdrawn; {$c->stale} accepted or disputed Assertions need a fresh Review.",
            '',
            '## Conclusions',
            '',
        ];
        if ($report->conclusions === []) {
            array_push($lines, 'No Assertion had been accepted at this time.', '');
        }
        foreach ($report->conclusions as $conclusion) {
            array_push($lines, ...self::conclusion($conclusion));
        }

        if ($report->vulnerabilities !== []) {
            array_push($lines, '## Vulnerabilities', '');
            foreach ($report->vulnerabilities as $vulnerability) {
                $readings = array_map(static fn ($r): string => "{$r->dimension->value} {$r->value->value} ({$r->assertion})", $vulnerability->readings);
                $lines[] = "- {$vulnerability->instance} ".self::inline($vulnerability->name).': '.implode(', ', $readings);
            }
            $lines[] = '';
        }

        array_push($lines, '## Limitations', '');
        if ($report->limitations === []) {
            array_push($lines, 'None recorded.', '');
        }
        foreach ($report->limitations as $limitation) {
            $lines[] = self::limitation($limitation);
        }
        $report->limitations === [] || $lines[] = '';

        return implode("\n", $lines);
    }

    /** @return list<string> */
    private static function conclusion(ReportConclusionData $c): array
    {
        $support = $c->independent_support;
        $lines = [
            "### {$c->reference} ({$c->type->value})",
            '',
            self::inline($c->statement),
            '',
            '- Confidence: '.($c->confidence === null ? 'not assessed' : $c->confidence->value),
            "- Review: {$c->review_status->value}".($c->reviewed_by === null ? '' : ", accepted by {$c->reviewed_by} at {$c->reviewed_at}"),
            "- Independent support: {$support->evidence_objects} Evidence Objects under {$support->supporting_observations} supporting Observations",
            '- Revision: '.$c->revision,
        ];
        $c->occurred->earliest === null && $c->occurred->latest === null || $lines[] = '- Occurred: '.($c->occurred->earliest ?? 'unknown').' to '.($c->occurred->latest ?? 'unknown');
        $c->subject === null || $lines[] = '- Subject: '.self::entity($c->subject);
        $c->object === null || $lines[] = '- Object: '.self::entity($c->object);
        $c->mitre_techniques === [] || $lines[] = '- ATT&CK: '.implode(', ', array_map(static fn ($t): string => $t->id.($t->name === null ? '' : ' '.self::inline($t->name)), $c->mitre_techniques));
        $lines[] = '- Observations: '.($c->observations === [] ? 'none' : implode(', ', $c->observations));
        $lines[] = '- Evidence: '.($c->evidence === [] ? 'none listed' : implode(', ', $c->evidence)).($c->restricted_evidence === 0 ? '' : " (and {$c->restricted_evidence} Restricted, not listed)");
        $lines[] = '';

        return $lines;
    }

    private static function limitation(ReportLimitationData $l): string
    {
        return "- {$l->kind->value}: {$l->assertion} ".self::inline($l->statement).' ('.self::inline($l->detail).')';
    }

    private static function entity(AssertionEntityData $entity): string
    {
        return "{$entity->reference} ".self::inline($entity->name);
    }

    /** One line, with the characters Markdown would act on escaped, so free text cannot add structure to the report. */
    private static function inline(string $text): string
    {
        $flat = trim((string) preg_replace('/\s+/u', ' ', $text));

        return (string) preg_replace('/([\\\\`*_{}\[\]<>#|!~])/', '\\\\$1', $flat);
    }
}
