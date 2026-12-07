<?php

declare(strict_types=1);

namespace App\Reports\Export;

use App\Data\ReportActionData;
use App\Data\ReportContentData;
use App\Data\ReportIndicatorData;
use App\Data\ReportStatementData;
use App\Reports\IncidentReport;

final class MarkdownRenderer implements Renderer
{
    public function render(IncidentReport $report, ReportContentData $content): string
    {
        $line = static fn (string $s): string => self::escape(trim((string) preg_replace('/\s+/u', ' ', $s)));
        $approved = $report->approver === null || $report->approved_at === null ? 'Not approved' : 'Approved by '.$line($report->approver->username).' on '.$report->approved_at->utc()->format('Y-m-d H:i').' UTC';

        $out = ["TLP:{$content->banner->value}", '', '# '.$line($content->incident_code).' Incident Report: '.$line($content->incident_title), ''];
        $out[] = 'Status: '.$content->incident_status->value.'. Generated '.$report->created_at->utc()->format('Y-m-d H:i').' UTC by '.$line($report->author->username).". {$approved}.";
        $out[] = '';
        $out[] = '## Summary';
        $out[] = '';
        $out[] = trim($content->summary) === '' ? 'No summary.' : self::longText($content->summary).$this->marks($content->summary_footnotes);
        $out[] = '';

        $out[] = '## Findings';
        $out[] = '';
        array_push($out, ...($content->findings === [] ? ['None.', ''] : $this->statements($content->findings, $line, ordered: true)));
        $out[] = '## Timeline';
        $out[] = '';
        array_push($out, ...($content->timeline === [] ? ['None.', ''] : $this->timeline($content, $line)));

        $out[] = '## Actions taken';
        $out[] = '';
        array_push($out, ...($content->actions_taken === [] ? ['None.', ''] : $this->actions($content->actions_taken, $line)));
        $out[] = '## Outstanding actions';
        $out[] = '';
        array_push($out, ...($content->outstanding_actions === [] ? ['None.', ''] : $this->actions($content->outstanding_actions, $line)));

        $out[] = '## Appendix: Indicators';
        $out[] = '';
        array_push($out, ...($content->indicators === [] ? ['None.', ''] : $this->indicators($content->indicators, $line)));

        $o = $content->omitted;
        $out[] = '## Left out';
        $out[] = '';
        $out[] = "A statement appears only when it is accepted and Supported. Left out: {$o->findings_not_supported} Findings not Supported, {$o->findings_refuted} Findings refuted, {$o->findings_unreviewed} Findings awaiting review, {$o->events_not_supported} Events not Supported, {$o->events_unreviewed} Events awaiting review, {$o->actions_not_supported} done actions not Supported, {$o->actions_abandoned} actions abandoned, {$o->actions_unreviewed} actions awaiting review, {$o->indicators_not_supported} Indicators not Supported, {$o->indicators_unreviewed} Indicators awaiting review.";
        $out[] = '';
        $out[] = "Export Ceiling TLP:{$content->ceiling->value}. Left out above it or as Restricted Evidence: statements {$o->above_ceiling}, cited records {$o->citations_withheld}.";
        $out[] = '';
        $out[] = $content->selectionNote();
        $out[] = '';
        $out[] = '## Sources';
        $out[] = '';
        foreach ($content->footnotes as $note) {
            $out[] = "[^{$note->n}]: ".$note->citation($line);
        }

        return implode("\n", $out)."\n";
    }

    /**
     * @param  callable(string): string  $line
     * @return list<string>
     */
    private function timeline(ReportContentData $content, callable $line): array
    {
        $out = [];
        foreach ($content->eventGroups() as $group) {
            if ($group['heading'] !== null) {
                $out[] = '### '.$line($group['heading']);
                $out[] = '';
                array_push($out, ...$this->statements($group['events'], $line, ordered: false));

                continue;
            }
            $out[] = '| Time | Event | Category | Hosts |';
            $out[] = '| --- | --- | --- | --- |';
            foreach ($group['events'] as $e) {
                $text = '**'.$line($e->code).'** '.$line($e->title).$this->marks($e->footnotes).($e->actorAndBasis() === '' ? '' : ' ('.$line($e->actorAndBasis()).')');
                trim($e->detail) === '' || $text .= ' '.self::escape(trim((string) preg_replace('/\s+/u', ' ', $e->detail)));
                $hosts = preg_replace('/^Hosts: /', '', $e->context);
                $out[] = '| '.$line($e->time ?? '').' | '.$text.' | '.$line($e->category ?? '').' | '.$line((string) $hosts).' |';
            }
            $out[] = '';
        }

        return $out;
    }

    /**
     * @param  list<ReportStatementData>  $statements
     * @param  callable(string): string  $line
     * @return list<string>
     */
    private function statements(array $statements, callable $line, bool $ordered): array
    {
        $out = [];
        foreach ($statements as $i => $s) {
            $marks = $this->marks($s->footnotes);
            $time = $s->time === null ? '' : "{$s->time} ";
            $out[] = ($ordered ? ($i + 1).'. ' : '- ')."{$time}**".$line($s->code).'** '.$line($s->title).$marks.($s->actorAndBasis() === '' ? '' : ' ('.$line($s->actorAndBasis()).')').($s->confidence === null ? '' : " (confidence {$s->confidence}%)");
            if ($s->context !== '') {
                $out[] = '';
                $out[] = '   '.$line($s->context);
            }
            if (trim($s->detail) !== '') {
                $out[] = '';
                $lines = array_map(static fn (string $l): string => '   '.$l, explode("\n", self::longText($s->detail)));
                $lines[array_key_last($lines)] .= $ordered ? $marks : '';
                array_push($out, ...$lines);
            }
        }
        $out[] = '';

        return $out;
    }

    /**
     * @param  list<ReportActionData>  $actions
     * @param  callable(string): string  $line
     * @return list<string>
     */
    private function actions(array $actions, callable $line): array
    {
        $out = [];
        foreach ($actions as $a) {
            $facts = [$a->status->value];
            $a->done_at === null || $facts[] = "done {$a->done_at}";
            $a->owner === null || $facts[] = 'owner '.$a->owner;
            $a->due === null || $facts[] = "due {$a->due}";
            $targets = array_map(static fn ($t): string => "{$t->relation->value} {$t->code} ({$t->name})", $a->targets);
            $out[] = '- **'.$line($a->code).'** '.$line($a->name).$this->marks($a->footnotes).' ('.$line(implode(', ', $facts)).')'
                .($targets === [] ? '' : ': '.$line(implode('; ', $targets)));
            if (trim($a->description) !== '') {
                $out[] = '';
                $out[] = '  '.self::escape(trim((string) preg_replace('/\s+/u', ' ', $a->description))).$this->marks($a->footnotes);
            }
        }
        $out[] = '';

        return $out;
    }

    /**
     * @param  list<ReportIndicatorData>  $indicators
     * @param  callable(string): string  $line
     * @return list<string>
     */
    private function indicators(array $indicators, callable $line): array
    {
        $out = [];
        foreach ($indicators as $i) {
            $valid = "valid from {$i->valid_from}".($i->valid_until === null ? '' : " until {$i->valid_until}");
            $out[] = '- **'.$line($i->code).'** '.$line($i->name).$this->marks($i->footnotes).' ('.$line($i->pattern_type->value.', '.$valid).($i->confidence === null ? '' : ", confidence {$i->confidence}%").')';
            $out[] = '';
            $out[] = '  '.$line(mb_strimwidth(trim($i->pattern), 0, 400, '...'));
        }
        $out[] = '';

        return $out;
    }

    /** @param list<int> $numbers */
    private function marks(array $numbers): string
    {
        return implode('', array_map(static fn (int $n): string => "[^{$n}]", $numbers));
    }

    public static function longText(string $text): string
    {
        return self::escapeFootnoteMarkers(self::neutraliseHtml(str_replace("\r", '', trim($text))));
    }

    private static function neutraliseHtml(string $text): string
    {
        return str_replace('<', '&lt;', $text);
    }

    private static function escapeFootnoteMarkers(string $text): string
    {
        return str_replace('[^', '\\[^', $text);
    }

    public static function escape(string $text): string
    {
        $text = (string) preg_replace('/([\\\\`*_\[\]()<>|])/', '\\\\$1', $text);

        return (string) preg_replace('/^(\s*)([#>+\-]|\d+\.)/m', '$1\\\\$2', $text);
    }
}
