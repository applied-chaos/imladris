<?php

declare(strict_types=1);

namespace App\Timeline;

use App\Citations\Citation;
use App\Citations\ClaimType;
use App\Data\EventData;
use App\Data\TimelineColumnData;
use App\Evidence\EvidenceAccess;
use App\Incidents\Incident;
use App\Jobs\GenerateTimelineExport;
use App\Models\Principal;
use App\Timeline\Export\CitedEvidence;
use App\Timeline\Export\CsvRenderer;
use App\Timeline\Export\ExportContext;
use App\Timeline\Export\ExportOptions;
use App\Timeline\Export\JsonRenderer;
use App\Timeline\Export\PdfRenderer;
use App\Timeline\Export\Renderer;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Timeline exports (ADR 0015, 0019): the request creates a `TimelineExport` row and queues the job; the job renders the
 * file and records its SHA-256 on the row, which the audit log keeps. Excerpts of Restricted Evidence are never included.
 */
final class TimelineExports
{
    public function __construct(private readonly Timeline $timeline) {}

    /** @throws NotFoundHttpException */
    public function find(Incident $incident, string $id): TimelineExport
    {
        return TimelineExport::query()->where('incident_id', $incident->id)->whereKey($id)->first() ?? throw new NotFoundHttpException('Export not found');
    }

    /** @param list<string> $columns */
    public function request(Incident $incident, ExportFormat $format, TimelineFilter $filter, array $columns, ExportOptions $options, Principal $author): TimelineExport
    {
        $export = TimelineExport::query()->create([
            'incident_id' => $incident->id,
            'format' => $format,
            'status' => ExportStatus::Queued,
            'filters' => $filter->toArray(),
            'columns' => $columns,
            'options' => $options->toArray(),
            'author_id' => $author->id,
        ]);
        GenerateTimelineExport::dispatch($export->id)->afterCommit();

        return $export;
    }

    /** Renders and stores the file. A finished export is left alone, and a rerun after a crash converges on the same row. */
    public function generate(string $id): void
    {
        $export = TimelineExport::query()->with('author')->find($id);
        if ($export === null || $export->status->finished()) {
            return;
        }
        $author = $export->author;
        if ($export->status === ExportStatus::Queued) {
            $export = $export->change($export->version, ['status' => ExportStatus::Running], $author);
        }

        $incident = Incident::query()->findOrFail($export->incident_id);
        $options = ExportOptions::fromArray($export->options);
        $filter = TimelineFilter::fromInput($export->filters);
        ['total' => $total, 'events' => $events] = $this->timeline->matching($incident, $filter, dropProposed: ! $options->includeProposed);
        $columns = array_map(static fn (string $k): TimelineColumnData => new TimelineColumnData($k, Columns::LABELS[$k] ?? $k), $export->columns);

        $content = $this->renderer($export->format)->render(new ExportContext(
            $incident->code,
            $incident->title,
            $export->created_at ?? Date::now()->toImmutable(),
            $author->username,
            $filter->describe(),
            $filter->toArray(),
            $options,
            $columns,
            $total,
            $events,
            $this->citations($incident, array_map(static fn (EventData $e): string => $e->code, $events)),
        ));
        $path = "timeline-exports/{$export->id}.{$export->format->value}";
        Storage::put($path, $content);

        $export->change($export->version, [
            'status' => ExportStatus::Succeeded,
            'sha256' => hash('sha256', $content),
            'size_bytes' => strlen($content),
            'event_count' => count($events),
            'path' => $path,
            'error' => null,
            'finished_at' => Date::now(),
        ], $author);
    }

    public function fail(string $id, string $message): void
    {
        $export = TimelineExport::query()->with('author')->find($id);
        if ($export === null || $export->status->finished()) {
            return;
        }
        $export->change($export->version, ['status' => ExportStatus::Failed, 'error' => $message, 'finished_at' => Date::now()], $export->author);
    }

    /**
     * @throws NotFoundHttpException
     * @throws ConflictHttpException
     */
    public function content(TimelineExport $export): string
    {
        if ($export->status !== ExportStatus::Succeeded || $export->path === null) {
            throw new ConflictHttpException("The export is {$export->status->value}.");
        }

        return Storage::get($export->path) ?? throw new NotFoundHttpException('The exported file is no longer available');
    }

    private function renderer(ExportFormat $format): Renderer
    {
        return match ($format) {
            ExportFormat::Csv => new CsvRenderer,
            ExportFormat::Json => new JsonRenderer,
            ExportFormat::Pdf => new PdfRenderer,
        };
    }

    /**
     * @param  list<string>  $eventCodes
     * @return array<string, list<CitedEvidence>>
     */
    private function citations(Incident $incident, array $eventCodes): array
    {
        $codes = [];
        foreach (Event::query()->where('incident_id', $incident->id)->whereIn('code', $eventCodes)->get(['id', 'code']) as $event) {
            $codes[$event->id] = $event->code;
        }
        $citations = Citation::query()->with('evidence')->where('claim_type', ClaimType::Event)->whereIn('claim_id', array_keys($codes))
            ->orderBy('created_at')->orderBy('id')->get();
        $restricted = array_keys(EvidenceAccess::named(array_values(array_unique(array_map(static fn (Citation $c): string => $c->evidence_id, $citations->all())))));

        $out = [];
        foreach ($citations as $citation) {
            $hidden = in_array($citation->evidence_id, $restricted, true);
            $out[$codes[$citation->claim_id]][] = new CitedEvidence(
                $citation->evidence->code,
                $citation->evidence->sha256,
                $citation->stance->value,
                $hidden ? '' : $citation->locator,
                $hidden ? '' : $citation->excerpt,
            );
        }

        return $out;
    }
}
