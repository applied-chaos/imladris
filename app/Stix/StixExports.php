<?php

declare(strict_types=1);

namespace App\Stix;

use App\Incidents\Incident;
use App\Jobs\GenerateStixExport;
use App\Models\Principal;
use App\Timeline\ExportStatus;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * STIX Incident exports (ADR 0021, 0019): the request creates a `StixExport` row and queues the job; the job maps the
 * Incident through the Export Ceiling and records the file's SHA-256 on the row, which the audit log keeps.
 */
final class StixExports
{
    public function __construct(private readonly StixMapper $mapper) {}

    /** @throws NotFoundHttpException */
    public function find(Incident $incident, string $id): StixExport
    {
        return StixExport::query()->with('author')->where('incident_id', $incident->id)->whereKey($id)->first() ?? throw new NotFoundHttpException('Export not found');
    }

    public function request(Incident $incident, StixSettings $settings, Principal $author): StixExport
    {
        $export = StixExport::query()->create([
            'incident_id' => $incident->id,
            'status' => ExportStatus::Queued,
            'options' => ['ceiling' => ($settings->ceiling ?? $incident->default_tlp)->value, 'name_individuals' => $settings->nameIndividuals],
            'author_id' => $author->id,
        ]);
        GenerateStixExport::dispatch($export->id)->afterCommit();

        return $export->load('author');
    }

    /** Builds and stores the bundle. A finished export is left alone, and a rerun after a crash converges on the same row. */
    public function generate(string $id): void
    {
        $export = StixExport::query()->with('author')->find($id);
        if ($export === null || $export->status->finished()) {
            return;
        }
        $author = $export->author;
        if ($export->status === ExportStatus::Queued) {
            $export = $export->change($export->version, ['status' => ExportStatus::Running], $author)->load('author');
        }

        $document = $this->mapper->incident(Incident::query()->findOrFail($export->incident_id), StixSettings::fromArray($export->options));
        $content = $document->json();
        $path = "stix-exports/{$export->id}.json";
        Storage::put($path, $content);

        $export->change($export->version, [
            'status' => ExportStatus::Succeeded,
            'sha256' => hash('sha256', $content),
            'size_bytes' => strlen($content),
            'object_count' => $document->objectCount,
            'omitted_above_ceiling' => $document->omittedAboveCeiling,
            'citations_withheld' => $document->citationsWithheld,
            'path' => $path,
            'error' => null,
            'finished_at' => Date::now(),
        ], $author);
    }

    public function fail(string $id, string $message): void
    {
        $export = StixExport::query()->with('author')->find($id);
        if ($export === null || $export->status->finished()) {
            return;
        }
        $export->change($export->version, ['status' => ExportStatus::Failed, 'error' => $message, 'finished_at' => Date::now()], $export->author);
    }

    /**
     * @throws NotFoundHttpException
     * @throws ConflictHttpException
     */
    public function content(StixExport $export): string
    {
        if ($export->status !== ExportStatus::Succeeded || $export->path === null) {
            throw new ConflictHttpException("The export is {$export->status->value}.");
        }

        return Storage::get($export->path) ?? throw new NotFoundHttpException('The exported file is no longer available');
    }
}
