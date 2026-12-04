<?php

declare(strict_types=1);

namespace App\ReferenceData;

use App\Models\Principal;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Loads an uploaded STIX bundle (ADR 0011, 0015). Safe to run twice: a finished import is left alone and a reload converges. */
final class ImportReferenceBundle implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 3600;

    public function __construct(public readonly string $importId) {}

    public function handle(LoadStixBundle $load): void
    {
        $import = ReferenceImport::query()->find($this->importId);
        if ($import === null || $import->status->finished()) {
            return;
        }
        $author = Principal::query()->findOrFail($import->author_id);
        if ($import->status === ImportStatus::Queued) {
            $import->change($import->version, ['status' => ImportStatus::Running], $author);
        }

        try {
            DB::transaction(function () use ($load, $author): void {
                $locked = ReferenceImport::query()->whereKey($this->importId)->lockForUpdate()->firstOrFail();
                if ($locked->status->finished()) {
                    return;
                }
                $raw = $locked->path === null ? null : Storage::get($locked->path);
                if ($raw === null) {
                    throw new InvalidBundle('The uploaded file is not in storage. The web service and the workers must share one disk: set FILESYSTEM_DISK=s3 on both');
                }
                $result = $load(StixBundle::parse($raw), $author);
                $locked->change($locked->version, [
                    'status' => ImportStatus::Succeeded,
                    'counts' => $result['counts'],
                    'skipped' => $result['skipped'],
                    'error' => null,
                    'finished_at' => Date::now(),
                ], $author);
            });
        } catch (InvalidBundle $invalid) {
            $this->fail($invalid->getMessage());

            return;
        }

        $this->discardUpload();
    }

    public function failed(Throwable $exception): void
    {
        $this->fail('The import stopped unexpectedly; try again');
    }

    private function fail(string $message): void
    {
        $import = ReferenceImport::query()->find($this->importId);
        if ($import === null || $import->status->finished()) {
            return;
        }
        $import->change($import->version, [
            'status' => ImportStatus::Failed,
            'error' => $message,
            'finished_at' => Date::now(),
        ], Principal::query()->findOrFail($import->author_id));
        $this->discardUpload();
    }

    private function discardUpload(): void
    {
        $import = ReferenceImport::query()->find($this->importId);
        if ($import?->path !== null) {
            Storage::delete($import->path);
        }
    }
}
