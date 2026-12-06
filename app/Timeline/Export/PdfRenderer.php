<?php

declare(strict_types=1);

namespace App\Timeline\Export;

use App\Data\EventData;
use App\Data\TimelineColumnData;
use App\Text\Markdown;
use Dompdf\Dompdf;
use Dompdf\Options;

/** A landscape table of the Timeline. Every value is escaped; nothing remote or scripted is loaded. */
final class PdfRenderer implements Renderer
{
    public function render(ExportContext $ctx): string
    {
        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('isJavascriptEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');

        $pdf = new Dompdf($options);
        $pdf->setPaper('A4', 'landscape');
        $pdf->loadHtml($this->document($ctx), 'UTF-8');
        $pdf->render();

        return $pdf->output();
    }

    public function document(ExportContext $ctx): string
    {
        $h = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $headers = array_map(static fn (TimelineColumnData $c): string => $c->label, $ctx->columns);
        if ($ctx->options->includeOriginal) {
            array_push($headers, ...Cells::originalHeaders());
        }

        $rows = '';
        foreach ($ctx->events as $event) {
            $cells = array_map(static fn (TimelineColumnData $c): string => Cells::value($ctx, $event, $c->key), $ctx->columns);
            if ($ctx->options->includeOriginal) {
                array_push($cells, ...Cells::original($event));
            }
            $html = [];
            foreach ($ctx->columns as $i => $column) {
                $html[] = $column->key === 'description' ? Markdown::toHtml($cells[$i]) : $h($cells[$i]);
            }
            foreach (array_slice($cells, count($ctx->columns)) as $extra) {
                $html[] = $h($extra);
            }
            $rows .= '<tr>'.implode('', array_map(static fn (string $c): string => '<td>'.$c.'</td>', $html)).'</tr>';
            if ($ctx->options->includeCitations) {
                foreach ($this->quotes($ctx, $event) as $quote) {
                    $rows .= '<tr class="quote"><td></td><td colspan="'.(count($cells) - 1).'">'.$h($quote).'</td></tr>';
                }
            }
        }
        $head = implode('', array_map(static fn (string $c): string => '<th>'.$h($c).'</th>', $headers));
        $count = count($ctx->events);

        return '<html><head><meta charset="utf-8"><style>'
            .'@page { margin: 18mm 12mm 16mm 12mm; }'
            .'body { font-family: "DejaVu Sans", sans-serif; font-size: 8pt; color: #111; }'
            .'h1 { font-size: 15pt; margin: 0 0 2mm 0; } p { margin: 0 0 1mm 0; color: #444; }'
            .'table { width: 100%; border-collapse: collapse; margin-top: 4mm; }'
            .'th { text-align: left; background: #eee; border-bottom: 1px solid #999; padding: 1mm; }'
            .'td { vertical-align: top; border-bottom: 1px solid #ddd; padding: 1mm; word-wrap: break-word; }'
            .'tr.quote td { color: #555; font-size: 7pt; border-bottom: 1px solid #eee; }'
            .'.footer { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 7pt; color: #666; }'
            .'.footer .page:after { content: "Page " counter(page); }'
            .'</style></head><body>'
            .'<div class="footer">'.$h($ctx->incidentCode).' Timeline <span class="page" style="float:right"></span></div>'
            .'<h1>'.$h($ctx->incidentCode).' Timeline</h1>'
            .'<p>'.$h($ctx->incidentTitle).'</p>'
            .'<p>Generated '.$h($ctx->generatedAt->format('Y-m-d H:i')).' UTC by '.$h($ctx->generatedBy).'</p>'
            .'<p>Filter: '.$h($ctx->filterText).'</p>'
            .'<p>'.$count.' of '.$ctx->total.' Events'.($ctx->ceiling === null ? '' : '. Export Ceiling TLP:'.$h($ctx->ceiling->value).', '.$ctx->omitted.' records left out').'</p>'
            .'<table><thead><tr>'.$head.'</tr></thead><tbody>'.$rows.'</tbody></table>'
            .'</body></html>';
    }

    /** @return list<string> */
    private function quotes(ExportContext $ctx, EventData $event): array
    {
        $lines = [];
        foreach ($ctx->citations[$event->code] ?? [] as $c) {
            $lines[] = "{$c->evidence} ({$c->stance})".($c->locator === '' ? '' : " {$c->locator}").($c->excerpt === '' ? '' : ": {$c->excerpt}");
        }

        return $lines;
    }
}
