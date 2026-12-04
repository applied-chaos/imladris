<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\TimelineExportData;
use App\Http\Requests\ExportTimelineRequest;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Records\Tlp;
use App\Timeline\Export\ExportOptions;
use App\Timeline\TimelineExport;
use App\Timeline\TimelineExports;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final class TimelineExportController extends Controller
{
    public function __construct(private readonly TimelineExports $exports) {}

    /**
     * Past and running exports, newest first.
     *
     * @return list<TimelineExportData>
     */
    #[Response(200, 'Exports', type: 'list<TimelineExportData>')]
    public function index(Request $request, string $code): array
    {
        $access = IncidentAccess::require($this->principal($request), $code, Role::Viewer);
        $request->validate(['limit' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $rows = TimelineExport::query()->with('author')->where('incident_id', $access->incident->id)
            ->orderByDesc('created_at')->orderByDesc('id')->limit($request->integer('limit', 20))->get();

        return array_values($rows->map(self::view(...))->all());
    }

    /**
     * Ask for an export of the Timeline as csv, json, pdf or stix (a STIX 2.1 bundle of the Events and the Observations they link, through the same mapping as the Incident export) with the given filters and columns. It runs as a job: follow `id` until `status` is `succeeded`, then download it. Excerpts of Restricted Evidence are never included. The finished export is recorded in the audit history with the file's SHA-256.
     */
    #[Response(202, 'The export job', type: 'TimelineExportData')]
    public function store(ExportTimelineRequest $request, string $code): JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Viewer);
        $export = $this->exports->request($access->incident, $request->exportFormat(), $request->filter(), $request->columns(), $request->options(), $principal);
        $export->load('author');

        return response()->json(self::view($export), 202);
    }

    /**
     * An export job and, once `succeeded`, the SHA-256 and size of its file.
     */
    #[Response(200, 'The export', type: 'TimelineExportData')]
    public function show(Request $request, string $code, string $export): TimelineExportData
    {
        $access = IncidentAccess::require($this->principal($request), $code, Role::Viewer);

        return self::view($this->exports->find($access->incident, $export));
    }

    /**
     * The exported file, with its SHA-256 in `X-Export-SHA256`. 409 until the export has succeeded.
     */
    #[Response(200, 'The file')]
    #[Response(409, 'The export has not succeeded')]
    public function download(Request $request, string $code, string $export): HttpResponse
    {
        $access = IncidentAccess::require($this->principal($request), $code, Role::Viewer);
        $item = $this->exports->find($access->incident, $export);
        $content = $this->exports->content($item);

        return response($content, 200, [
            'Content-Type' => $item->format->mediaType(),
            'Content-Disposition' => "attachment; filename=\"{$access->incident->code}-timeline.{$item->format->extension()}\"",
            'X-Export-SHA256' => (string) $item->sha256,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private static function view(TimelineExport $e): TimelineExportData
    {
        return new TimelineExportData(
            $e->id,
            $e->format,
            $e->status,
            $e->sha256,
            $e->size_bytes,
            $e->event_count,
            $e->error,
            $e->author->username,
            $e->created_at?->toIso8601ZuluString() ?? '',
            $e->finished_at?->toIso8601ZuluString(),
            $e->version,
            ExportOptions::fromArray($e->options)->ceiling ?? Tlp::Clear,
            $e->omitted_above_ceiling,
        );
    }
}
