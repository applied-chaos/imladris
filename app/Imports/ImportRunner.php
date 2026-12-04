<?php

declare(strict_types=1);

namespace App\Imports;

use App\Incidents\Incident;
use App\Models\Principal;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/** Validates and applies one Import's bundle in a single transaction; the same code serves the inline path and the queued job. */
final class ImportRunner
{
    public function __construct(private readonly BundleReader $reader, private readonly ApplyBundle $apply) {}

    /**
     * On success the Import is `succeeded` with its ledger written. When the bundle is refused nothing changed and
     * `InvalidBundle` is thrown for the caller to record or report.
     *
     * @throws InvalidBundle
     */
    public function run(Import $import, string $raw): Import
    {
        return DB::transaction(function () use ($import, $raw): Import {
            $bundle = $this->reader->read($raw, $import->content_type);
            $incident = Incident::query()->findOrFail($import->incident_id);
            $author = Principal::query()->findOrFail($import->author_id);
            ($this->apply)($incident, $import, $bundle, $author);

            return Import::query()->whereKey($import->id)->firstOrFail()->change($import->version, [
                'status' => ImportRunStatus::Succeeded,
                'bundle_version' => $bundle->version,
                'source' => $bundle->source,
                'parser' => $bundle->parser?->toArray(),
                'problems' => [],
                'finished_at' => Date::now(),
                'path' => null,
            ], $author);
        });
    }
}
