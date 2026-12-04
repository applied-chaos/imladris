<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Timeline\TimelineExports;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Renders a requested Timeline export (ADR 0015). Safe to run twice: a finished export is left alone. */
final class GenerateTimelineExport implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 900;

    public function __construct(public readonly string $exportId) {}

    public function handle(TimelineExports $exports): void
    {
        $exports->generate($this->exportId);
    }

    public function failed(Throwable $exception): void
    {
        app(TimelineExports::class)->fail($this->exportId, 'The export stopped unexpectedly; request it again');
    }
}
