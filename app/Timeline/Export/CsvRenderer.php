<?php

declare(strict_types=1);

namespace App\Timeline\Export;

use App\Data\TimelineColumnData;
use RuntimeException;

final class CsvRenderer implements Renderer
{
    public function render(ExportContext $ctx): string
    {
        $out = fopen('php://temp', 'w+') ?: throw new RuntimeException('Cannot open a temporary stream');
        self::put($out, [
            ...array_map(static fn (TimelineColumnData $c): string => $c->label, $ctx->columns),
            ...($ctx->options->includeOriginal ? Cells::originalHeaders() : []),
        ]);
        foreach ($ctx->events as $event) {
            self::put($out, [
                ...array_map(static fn (TimelineColumnData $c): string => Cells::value($ctx, $event, $c->key), $ctx->columns),
                ...($ctx->options->includeOriginal ? Cells::original($event) : []),
            ]);
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return $csv === false ? '' : $csv;
    }

    /**
     * @param  resource  $out
     * @param  list<string>  $row
     */
    private static function put($out, array $row): void
    {
        fputcsv($out, array_map(self::safe(...), $row), ',', '"', '\\', "\r\n");
    }

    /** Stops a spreadsheet reading analyst-written text as a formula. */
    private static function safe(string $text): string
    {
        return $text !== '' && str_contains("=+-@\t\r", $text[0]) && preg_match('/^[+-]?\d+(\.\d+)?$/', $text) !== 1 ? "'{$text}" : $text;
    }
}
