<?php

declare(strict_types=1);

namespace App\Reports\Export;

use App\Data\ReportContentData;
use App\Data\ReportFootnoteData;
use App\Data\ReportStatementData;
use App\Reports\IncidentReport;

/** Markdown with `[^n]` footnotes. Every value from the case is escaped so it reads as text, never as markup. */
final class MarkdownRenderer implements Renderer
{
    public function render(IncidentReport $report, ReportContentData $content): string
    {
        $e = self::escape(...);
        $line = static fn (string $s): string => self::escape(trim((string) preg_replace('/\s+/u', ' ', $s)));
        $approved = $report->approver === null || $report->approved_at === null ? 'Not approved' : 'Approved by '.$line($report->approver->username).' on '.$report->approved_at->utc()->format('Y-m-d H:i').' UTC';

        $out = ["TLP:{$content->banner->value}", '', '# '.$line($content->incident_code).' Incident Report: '.$line($content->incident_title), ''];
        $out[] = 'Status: '.$content->incident_status->value.'. Generated '.($report->created_at?->utc()->format('Y-m-d H:i') ?? '').' UTC by '.$line($report->author->username).". {$approved}.";
        $out[] = '';
        $out[] = '## Summary';
        $out[] = '';
        $out[] = trim($content->summary) === '' ? 'No summary.' : $e(trim($content->summary)).$this->marks($content->summary_footnotes);
        $out[] = '';

        $out[] = '## Findings';
        $out[] = '';
        array_push($out, ...($content->findings === [] ? ['None.', ''] : $this->statements($content->findings, $line, $e, ordered: true)));
        $out[] = '## Timeline';
        $out[] = '';
        array_push($out, ...($content->timeline === [] ? ['None.', ''] : $this->statements($content->timeline, $line, $e, ordered: false)));

        $o = $content->omitted;
        $out[] = '## Left out';
        $out[] = '';
        $out[] = "A statement appears only when it is accepted and Supported. Left out: {$o->findings_not_supported} Findings not Supported, {$o->findings_refuted} Findings refuted, {$o->findings_unreviewed} Findings awaiting review, {$o->events_not_supported} Events not Supported, {$o->events_unreviewed} Events awaiting review.";
        $out[] = '';
        $out[] = "Export Ceiling TLP:{$content->ceiling->value}. Left out above it or as Restricted Evidence: statements {$o->above_ceiling}, cited records {$o->citations_withheld}.";
        $out[] = '';
        $out[] = '## Sources';
        $out[] = '';
        foreach ($content->footnotes as $note) {
            $out[] = "[^{$note->n}]: ".$this->source($note, $line);
        }

        return implode("\n", $out)."\n";
    }

    /**
     * @param  list<ReportStatementData>  $statements
     * @param  callable(string): string  $line
     * @param  callable(string): string  $e
     * @return list<string>
     */
    private function statements(array $statements, callable $line, callable $e, bool $ordered): array
    {
        $out = [];
        foreach ($statements as $i => $s) {
            $marks = $this->marks($s->footnotes);
            $time = $s->time === null ? '' : "{$s->time} ";
            $out[] = ($ordered ? ($i + 1).'. ' : '- ')."{$time}**".$line($s->code).'** '.$line($s->text).$marks.($s->confidence === null ? '' : " (confidence {$s->confidence}%)");
            if (trim($s->detail) !== '') {
                $out[] = '';
                $lines = array_map(static fn (string $l): string => '   '.$l, explode("\n", $e(trim($s->detail))));
                $lines[array_key_last($lines)] .= $ordered ? $marks : '';
                array_push($out, ...$lines);
            }
        }
        $out[] = '';

        return $out;
    }

    /** @param list<int> $numbers */
    private function marks(array $numbers): string
    {
        return implode('', array_map(static fn (int $n): string => "[^{$n}]", $numbers));
    }

    /** @param callable(string): string $line */
    private function source(ReportFootnoteData $note, callable $line): string
    {
        $parts = match ($note->kind) {
            'evidence' => [$line($note->reference), '"'.$line($note->title).'"', "sha256 {$note->sha256}", $note->stance],
            'claim' => [$line($note->reference), '"'.$line($note->title).'"', $note->stance],
            default => [$line($note->reference), $line($note->title)],
        };
        $text = implode(', ', $parts);
        if ($note->locator !== '') {
            $text .= ', '.$line($note->locator);
        }
        if ($note->excerpt !== '') {
            $text .= ': "'.$line($note->excerpt).'"';
        }

        return $text.' (cited by '.$line($note->via).')';
    }

    public static function escape(string $text): string
    {
        $text = (string) preg_replace('/([\\\\`*_\[\]()<>|])/', '\\\\$1', $text);

        return (string) preg_replace('/^(\s*)([#>+\-]|\d+\.)/m', '$1\\\\$2', $text);
    }
}
