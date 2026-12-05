<?php

declare(strict_types=1);

namespace App\Imports;

use App\Dev\Snapshots\DevSnapshots;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Records\Codes;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Submitting Import Bundles: small ones run inline, large ones queue, and the same bytes sent twice are one Import. */
final class Imports
{
    public function __construct(private readonly ImportRunner $runner, private readonly DevSnapshots $snapshots, private readonly NvdPrepass $nvd) {}

    public static function maxBytes(): int
    {
        return self::bytes('max_bytes');
    }

    private static function bytes(string $key): int
    {
        $value = config("imports.{$key}");

        return is_int($value) ? $value : 0;
    }

    /** @throws NotFoundHttpException */
    public function find(Incident $incident, string $code): Import
    {
        return Import::query()->where('incident_id', $incident->id)->where('code', $code)->first()
            ?? throw new NotFoundHttpException('Import not found');
    }

    /** @throws InvalidBundle for an inline bundle that is refused; nothing is stored then */
    public function submit(Incident $incident, Principal $author, string $raw, ?string $contentType): Submission
    {
        $sha = hash('sha256', $raw);
        $existing = $this->standing($incident, $sha);
        if ($existing !== null) {
            return new Submission($existing, true);
        }

        $inline = strlen($raw) <= self::bytes('inline_max_bytes');
        if ($inline) {
            $this->nvd->runRaw($raw, $contentType, $author);
        }

        try {
            return $inline ? $this->inline($incident, $author, $raw, $contentType, $sha) : $this->queue($incident, $author, $raw, $contentType, $sha);
        } catch (UniqueConstraintViolationException) {
            return new Submission($this->standing($incident, $sha) ?? throw new NotFoundHttpException('Import not found'), true);
        }
    }

    /** The Import already holding these bytes: queued, running or succeeded, and not rolled back. */
    private function standing(Incident $incident, string $sha): ?Import
    {
        return Import::query()->where('incident_id', $incident->id)->where('bundle_sha256', $sha)->whereNull('rolled_back_at')
            ->where('status', '!=', ImportRunStatus::Failed)->first();
    }

    private function inline(Incident $incident, Principal $author, string $raw, ?string $contentType, string $sha): Submission
    {
        return DB::transaction(fn (): Submission => new Submission($this->runner->run($this->create($incident, $author, $contentType, $sha, ImportRunStatus::Running, null), $raw), false));
    }

    private function queue(Incident $incident, Principal $author, string $raw, ?string $contentType, string $sha): Submission
    {
        $path = 'imports/'.Str::uuid7().'.bundle';
        Storage::put($path, $raw);
        try {
            $import = DB::transaction(function () use ($incident, $author, $contentType, $sha, $path): Import {
                $import = $this->create($incident, $author, $contentType, $sha, ImportRunStatus::Queued, $path);
                RunImport::dispatch($import->id)->afterCommit();

                return $import;
            });
        } catch (UniqueConstraintViolationException $e) {
            Storage::delete($path);
            throw $e;
        }

        return new Submission($import, false);
    }

    private function create(Incident $incident, Principal $author, ?string $contentType, string $sha, ImportRunStatus $status, ?string $path): Import
    {
        $snapshot = $this->snapshots->beforeImport($incident);
        $code = Codes::next($incident, 'IM', 'imports');
        if ($snapshot !== null) {
            $this->snapshots->relabel($snapshot, "before {$code} into {$incident->code}");
        }

        return Import::query()->create([
            'incident_id' => $incident->id,
            'code' => $code,
            'status' => $status,
            'problems' => [],
            'bundle_sha256' => $sha,
            'content_type' => $contentType,
            'path' => $path,
            'author_id' => $author->id,
        ]);
    }
}
