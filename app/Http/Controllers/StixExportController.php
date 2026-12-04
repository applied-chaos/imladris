<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\StixExportData;
use App\Http\Requests\ExportStixRequest;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Stix\StixExport;
use App\Stix\StixExports;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class StixExportController extends Controller
{
    public function __construct(private readonly StixExports $exports) {}

    /**
     * Past and running STIX exports, newest first (a person, Viewer or above).
     *
     * @return list<StixExportData>
     */
    #[Response(200, 'Exports', type: 'list<StixExportData>')]
    public function index(Request $request, string $code): array
    {
        $access = IncidentAccess::requireHuman($this->principal($request), $code, Role::Viewer);
        $rows = StixExport::query()->with('author')->where('incident_id', $access->incident->id)->orderByDesc('created_at')->orderByDesc('id')->get();

        return array_values($rows->map(StixExportData::of(...))->all());
    }

    /**
     * Ask for the Incident as a STIX 2.1 bundle (ADR 0021; a person, Viewer or above). Only accepted claims leave, Findings and Verdicts only when Supported; records marked above `ceiling` (the Incident default TLP when omitted), Restricted Evidence and Citations to either are left out and counted. Authors are the organisation unless a Lead sets `name_individuals`. It runs as a job: follow `id` until `status` is `succeeded`, then download it. The finished export is recorded in the audit history with the file's SHA-256. Works on a closed Incident.
     */
    #[Response(202, 'The export job', type: 'StixExportData')]
    #[Response(403, 'Only a Lead may name individuals')]
    public function store(ExportStixRequest $request, string $code): JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::requireHuman($principal, $code, Role::Viewer);
        $settings = $request->settings();
        if ($settings->nameIndividuals && IncidentAccess::roleOf($principal, $access->incident) !== Role::Lead) {
            throw new AccessDeniedHttpException('Only a Lead may name individuals in an export.');
        }

        return response()->json(StixExportData::of($this->exports->request($access->incident, $settings, $principal)), 202);
    }

    /**
     * An export job and, once `succeeded`, the SHA-256 and size of its file.
     */
    #[Response(200, 'The export', type: 'StixExportData')]
    public function show(Request $request, string $code, string $export): StixExportData
    {
        $access = IncidentAccess::requireHuman($this->principal($request), $code, Role::Viewer);

        return StixExportData::of($this->exports->find($access->incident, $export));
    }

    /**
     * The bundle, with its SHA-256 in `X-Export-SHA256`. 409 until the export has succeeded.
     */
    #[Response(200, 'The file')]
    #[Response(409, 'The export has not succeeded')]
    public function download(Request $request, string $code, string $export): HttpResponse
    {
        $access = IncidentAccess::requireHuman($this->principal($request), $code, Role::Viewer);
        $item = $this->exports->find($access->incident, $export);
        $content = $this->exports->content($item);

        return response($content, 200, [
            'Content-Type' => 'application/stix+json;version=2.1',
            'Content-Disposition' => "attachment; filename=\"{$access->incident->code}-stix.json\"",
            'X-Export-SHA256' => (string) $item->sha256,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
