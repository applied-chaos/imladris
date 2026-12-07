<?php

declare(strict_types=1);

namespace App\Reports\Export;

use App\Data\ReportActionData;
use App\Data\ReportContentData;
use App\Data\ReportIndicatorData;
use App\Data\ReportStatementData;
use App\Reports\IncidentReport;
use App\Text\Markdown;
use Dompdf\Dompdf;
use Dompdf\Options;

/** The Report as an A4 document. Every value is escaped; nothing remote or scripted is loaded. */
final class PdfRenderer implements Renderer
{
    public function render(IncidentReport $report, ReportContentData $content): string
    {
        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('isJavascriptEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');

        $pdf = new Dompdf($options);
        $pdf->setPaper('A4');
        $pdf->loadHtml($this->document($report, $content), 'UTF-8');
        $pdf->render();

        return $pdf->output();
    }

    public function document(IncidentReport $report, ReportContentData $content): string
    {
        $h = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $approved = $report->approver === null || $report->approved_at === null ? 'Not approved' : 'Approved by '.$h($report->approver->username).' on '.$report->approved_at->utc()->format('Y-m-d H:i').' UTC';
        $o = $content->omitted;

        $notes = '';
        foreach ($content->footnotes as $note) {
            $notes .= '<li value="'.$note->n.'">'.$h($note->citation(static fn (string $text): string => $text)).'</li>';
        }

        return '<html><head><meta charset="utf-8"><style>'
            .'@page { margin: 22mm 16mm 18mm 16mm; }'
            .'body { font-family: "DejaVu Sans", sans-serif; font-size: 9pt; color: #111; }'
            .'h1 { font-size: 16pt; margin: 0 0 2mm 0; } h2 { font-size: 12pt; margin: 7mm 0 2mm 0; border-bottom: 1px solid #999; }'
            .'p { margin: 0 0 2mm 0; } .meta { color: #444; } .detail { color: #333; margin: 0 0 2mm 6mm; }'
            .'.banner { font-weight: bold; border: 1px solid #111; padding: 1mm 2mm; display: inline-block; margin-bottom: 3mm; }'
            .'sup { font-size: 6.5pt; } ol.sources li { font-size: 7.5pt; margin-bottom: 1mm; word-wrap: break-word; }'
            .'.footer { position: fixed; bottom: -12mm; left: 0; right: 0; font-size: 7pt; color: #666; }'
            .'.footer .page:after { content: "Page " counter(page); }'
            .'</style></head><body>'
            .'<div class="footer">TLP:'.$h($content->banner->value).' '.$h($content->incident_code).' Incident Report <span class="page" style="float:right"></span></div>'
            .'<div class="banner">TLP:'.$h($content->banner->value).'</div>'
            .'<h1>'.$h($content->incident_code).' Incident Report: '.$h($content->incident_title).'</h1>'
            .'<p class="meta">Status: '.$h($content->incident_status->value).'. Generated '.$report->created_at->utc()->format('Y-m-d H:i').' UTC by '.$h($report->author->username).'. '.$approved.'.</p>'
            .'<h2>Summary</h2>'.(trim($content->summary) === '' ? '<p>No summary.</p>' : '<div>'.Markdown::toHtml($content->summary).self::sup($content->summary_footnotes).'</div>')
            .'<h2>Findings</h2>'.$this->statements($content->findings, $h, narrativeFootnoted: true)
            .'<h2>Timeline</h2>'.$this->timeline($content, $h)
            .'<h2>Actions taken</h2>'.$this->actions($content->actions_taken, $h)
            .'<h2>Outstanding actions</h2>'.$this->actions($content->outstanding_actions, $h)
            .'<h2>Appendix: Indicators</h2>'.$this->indicators($content->indicators, $h)
            .'<h2>Left out</h2><p class="meta">A statement appears only when it is accepted and Supported. Left out: '
            ."{$o->findings_not_supported} Findings not Supported, {$o->findings_refuted} Findings refuted, {$o->findings_unreviewed} Findings awaiting review, {$o->events_not_supported} Events not Supported, {$o->events_unreviewed} Events awaiting review, {$o->actions_not_supported} done actions not Supported, {$o->actions_abandoned} actions abandoned, {$o->actions_unreviewed} actions awaiting review, {$o->indicators_not_supported} Indicators not Supported, {$o->indicators_unreviewed} Indicators awaiting review.</p>"
            .'<p class="meta">Export Ceiling TLP:'.$h($content->ceiling->value).". Left out above it or as Restricted Evidence: statements {$o->above_ceiling}, cited records {$o->citations_withheld}.</p>"
            .'<p class="meta">'.$h($content->selectionNote()).'</p>'
            .'<h2>Sources</h2><ol class="sources">'.$notes.'</ol>'
            .'</body></html>';
    }

    /** @param  callable(string): string  $h */
    private function timeline(ReportContentData $content, callable $h): string
    {
        if ($content->timeline === []) {
            return '<p>None.</p>';
        }
        $out = '';
        foreach ($content->eventGroups() as $group) {
            if ($group['heading'] !== null) {
                $out .= '<h3>'.$h($group['heading']).'</h3>'.$this->statements($group['events'], $h);

                continue;
            }
            $out .= '<table style="width:100%; border-collapse: collapse"><tr><th align="left">Time</th><th align="left">Event</th><th align="left">Category</th><th align="left">Hosts</th></tr>';
            foreach ($group['events'] as $e) {
                $out .= '<tr><td valign="top">'.$h($e->time ?? '').'</td><td valign="top"><b>'.$h($e->code).'</b> '.$h($e->title).self::sup($e->footnotes).($e->actorAndBasis() === '' ? '' : ' ('.$h($e->actorAndBasis()).')')
                    .(trim($e->detail) === '' ? '' : '<div class="detail">'.Markdown::toHtml($e->detail).'</div>').'</td><td valign="top">'.$h($e->category ?? '')
                    .'</td><td valign="top">'.$h((string) preg_replace('/^Hosts: /', '', $e->context)).'</td></tr>';
            }
            $out .= '</table>';
        }

        return $out;
    }

    /**
     * @param  list<ReportStatementData>  $statements
     * @param  callable(string): string  $h
     */
    private function statements(array $statements, callable $h, bool $narrativeFootnoted = false): string
    {
        if ($statements === []) {
            return '<p>None.</p>';
        }
        $out = '';
        foreach ($statements as $s) {
            $marks = self::sup($s->footnotes);
            $out .= '<p>'.($s->time === null ? '' : $h($s->time).' ').'<b>'.$h($s->code).'</b> '.$h($s->title).$marks
                .($s->actorAndBasis() === '' ? '' : ' ('.$h($s->actorAndBasis()).')')
                .($s->confidence === null ? '' : ' (confidence '.$s->confidence.'%)').'</p>';
            if ($s->context !== '') {
                $out .= '<p class="detail">'.$h($s->context).'</p>';
            }
            if (trim($s->detail) !== '') {
                $out .= '<div class="detail">'.Markdown::toHtml($s->detail).($narrativeFootnoted ? $marks : '').'</div>';
            }
        }

        return $out;
    }

    /**
     * @param  list<ReportActionData>  $actions
     * @param  callable(string): string  $h
     */
    private function actions(array $actions, callable $h): string
    {
        if ($actions === []) {
            return '<p>None.</p>';
        }
        $out = '';
        foreach ($actions as $a) {
            $facts = [$a->status->value];
            $a->done_at === null || $facts[] = "done {$a->done_at}";
            $a->owner === null || $facts[] = 'owner '.$a->owner;
            $a->due === null || $facts[] = "due {$a->due}";
            $targets = array_map(static fn ($t): string => "{$t->relation->value} {$t->code} ({$t->name})", $a->targets);
            $out .= '<p><b>'.$h($a->code).'</b> '.$h($a->name).self::sup($a->footnotes).' ('.$h(implode(', ', $facts)).')'.($targets === [] ? '' : ': '.$h(implode('; ', $targets))).'</p>';
            if (trim($a->description) !== '') {
                $out .= '<p class="detail">'.nl2br($h(trim($a->description))).self::sup($a->footnotes).'</p>';
            }
        }

        return $out;
    }

    /**
     * @param  list<ReportIndicatorData>  $indicators
     * @param  callable(string): string  $h
     */
    private function indicators(array $indicators, callable $h): string
    {
        if ($indicators === []) {
            return '<p>None.</p>';
        }
        $out = '';
        foreach ($indicators as $i) {
            $valid = "valid from {$i->valid_from}".($i->valid_until === null ? '' : " until {$i->valid_until}");
            $out .= '<p><b>'.$h($i->code).'</b> '.$h($i->name).self::sup($i->footnotes).' ('.$h($i->pattern_type->value.', '.$valid).($i->confidence === null ? '' : ', confidence '.$i->confidence.'%').')</p>'
                .'<p class="detail">'.$h(mb_strimwidth(trim($i->pattern), 0, 400, '...')).'</p>';
        }

        return $out;
    }

    /** @param list<int> $numbers */
    private static function sup(array $numbers): string
    {
        return $numbers === [] ? '' : '<sup>'.implode(',', $numbers).'</sup>';
    }
}
