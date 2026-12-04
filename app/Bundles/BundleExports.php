<?php

declare(strict_types=1);

namespace App\Bundles;

use App\Incidents\Incident;
use App\Jobs\GenerateBundleExport;
use App\Models\Principal;
use App\Timeline\ExportStatus;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Full Incident Import Bundle exports (ADR 0005, 0019, Lead only, no Export Ceiling): the request creates a
 * `BundleExport` row and queues the job; the job writes the bundle and records its SHA-256 on the row, which the audit log keeps.
 */
final class BundleExports
{
    public function __construct(private readonly BundleBuilder $builder) {}

    /** @throws NotFoundHttpException */
    public function find(Incident $incident, string $id): BundleExport
    {
        return BundleExport::query()->with('author')->where('incident_id', $incident->id)->whereKey($id)->first() ?? throw new NotFoundHttpException('Export not found');
    }

    public function request(Incident $incident, Principal $author): BundleExport
    {
        $export = BundleExport::query()->create(['incident_id' => $incident->id, 'status' => ExportStatus::Queued, 'author_id' => $author->id]);
        GenerateBundleExport::dispatch($export->id)->afterCommit();

        return $export->load('author');
    }

    /** Builds and stores the bundle. A finished export is left alone, and a rerun after a crash converges on the same row. */
    public function generate(string $id): void
    {
        $export = BundleExport::query()->with('author')->find($id);
        if ($export === null || $export->status->finished()) {
            return;
        }
        $author = $export->author;
        if ($export->status === ExportStatus::Queued) {
            $export = $export->change($export->version, ['status' => ExportStatus::Running], $author)->load('author');
        }

        $bundle = $this->builder->build(Incident::query()->findOrFail($export->incident_id));
        $content = json_encode($bundle, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
        $path = "bundle-exports/{$export->id}.json";
        Storage::put($path, $content);

        $export->change($export->version, [
            'status' => ExportStatus::Succeeded,
            'sha256' => hash('sha256', $content),
            'size_bytes' => strlen($content),
            'record_count' => count($bundle['records']),
            'withheld_evidence' => $this->builder->withheldEvidence,
            'withheld_citations' => $this->builder->withheldCitations,
            'path' => $path,
            'error' => null,
            'finished_at' => Date::now(),
        ], $author);
    }

    public function fail(string $id, string $message): void
    {
        $export = BundleExport::query()->with('author')->find($id);
        if ($export === null || $export->status->finished()) {
            return;
        }
        $export->change($export->version, ['status' => ExportStatus::Failed, 'error' => $message, 'finished_at' => Date::now()], $export->author);
    }

    /**
     * @throws NotFoundHttpException
     * @throws ConflictHttpException
     */
    public function content(BundleExport $export): string
    {
        if ($export->status !== ExportStatus::Succeeded || $export->path === null) {
            throw new ConflictHttpException("The export is {$export->status->value}.");
        }

        return Storage::get($export->path) ?? throw new NotFoundHttpException('The exported file is no longer available');
    }
}
