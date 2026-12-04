<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Reports\ReportExports;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Renders a requested Report export (ADR 0015). Safe to run twice: a finished export is left alone. */
final class GenerateReportExport implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 900;

    public function __construct(public readonly string $exportId) {}

    public function handle(ReportExports $exports): void
    {
        $exports->generate($this->exportId);
    }

    public function failed(Throwable $exception): void
    {
        app(ReportExports::class)->fail($this->exportId, 'The export stopped unexpectedly; request it again');
    }
}
