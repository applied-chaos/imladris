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
    public function __construct(private readonly BundleReader $reader, private readonly ApplyBundle $apply, private readonly NvdPrepass $nvd) {}

    /**
     * On success the Import is `succeeded` with its ledger written. When the bundle is refused nothing changed and
     * `InvalidBundle` is thrown for the caller to record or report.
     *
     * @throws InvalidBundle
     */
    public function run(Import $import, string $raw): Import
    {
        $bundle = $this->reader->read($raw, $import->content_type);
        $author = Principal::query()->findOrFail($import->author_id);
        // A no-op when `Imports::submit()` already ran it for an inline bundle; the queued path does its lookups here, outside the transaction.
        $this->nvd->run($bundle, $author);

        return DB::transaction(function () use ($import, $bundle, $author): Import {
            $incident = Incident::query()->findOrFail($import->incident_id);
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
