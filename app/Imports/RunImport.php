<?php

declare(strict_types=1);

namespace App\Imports;

use App\Models\Principal;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Validates and applies a queued bundle (ADR 0015). Safe to run twice: a finished Import is left alone, and a refused bundle changed nothing. */
final class RunImport implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 3600;

    public function __construct(public readonly string $importId) {}

    public function handle(ImportRunner $runner): void
    {
        $import = Import::query()->find($this->importId);
        if ($import === null || $import->status->finished()) {
            return;
        }
        $author = Principal::query()->findOrFail($import->author_id);
        if ($import->status === ImportRunStatus::Queued) {
            $import = $import->change($import->version, ['status' => ImportRunStatus::Running], $author);
        }
        $raw = $import->path === null ? null : Storage::get($import->path);
        if ($raw === null) {
            $this->refuse(['The uploaded bundle is not in storage. The web service and the workers must share one disk: set FILESYSTEM_DISK=s3 on both']);

            return;
        }

        try {
            $runner->run($import, $raw);
        } catch (InvalidBundle $invalid) {
            $this->refuse($invalid->problems);

            return;
        }
        $this->discard($import->path);
    }

    public function failed(Throwable $exception): void
    {
        $this->refuse(['The import stopped unexpectedly; send the bundle again']);
    }

    /** @param list<string> $problems */
    private function refuse(array $problems): void
    {
        $import = Import::query()->find($this->importId);
        if ($import === null || $import->status->finished()) {
            return;
        }
        $import->change($import->version, [
            'status' => ImportRunStatus::Failed,
            'problems' => $problems,
            'finished_at' => Date::now(),
            'path' => null,
        ], Principal::query()->findOrFail($import->author_id));
        $this->discard($import->path);
    }

    private function discard(?string $path): void
    {
        if ($path !== null) {
            Storage::delete($path);
        }
    }
}
