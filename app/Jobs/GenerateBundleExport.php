<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Bundles\BundleExports;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Writes a requested Import Bundle export (ADR 0015). Safe to run twice: a finished export is left alone. */
final class GenerateBundleExport implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 900;

    public function __construct(public readonly string $exportId) {}

    public function handle(BundleExports $exports): void
    {
        $exports->generate($this->exportId);
    }

    public function failed(Throwable $exception): void
    {
        app(BundleExports::class)->fail($this->exportId, 'The export stopped unexpectedly; request it again');
    }
}
