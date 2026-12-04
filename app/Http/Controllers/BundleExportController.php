<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Bundles\BundleExport;
use App\Bundles\BundleExports;
use App\Data\BundleExportData;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final class BundleExportController extends Controller
{
    public function __construct(private readonly BundleExports $exports) {}

    /**
     * Past and running bundle exports, newest first (Lead, a person).
     *
     * @return list<BundleExportData>
     */
    #[Response(200, 'Exports', type: 'list<BundleExportData>')]
    public function index(Request $request, string $code): array
    {
        $access = IncidentAccess::requireHuman($this->principal($request), $code, Role::Lead);
        $rows = BundleExport::query()->with('author')->where('incident_id', $access->incident->id)->orderByDesc('created_at')->orderByDesc('id')->get();

        return array_values($rows->map(BundleExportData::of(...))->all());
    }

    /**
     * Ask for the whole Incident as an Import Bundle (Lead, a person). Every live claim leaves with its Review State, markings and Citations; there is no Export Ceiling. Evidence bytes do not: Citations name Evidence by code and SHA-256, so upload the same Evidence to the new Incident before importing the bundle there. Restricted Evidence is cited by code and hash only, and status changes stay behind. It runs as a job: follow `id` until `status` is `succeeded`, then download it. The finished export is recorded in the audit history with the file's SHA-256. Works on a closed Incident.
     */
    #[Response(202, 'The export job', type: 'BundleExportData')]
    public function store(Request $request, string $code): JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::requireHuman($principal, $code, Role::Lead);

        return response()->json(BundleExportData::of($this->exports->request($access->incident, $principal)), 202);
    }

    /**
     * An export job and, once `succeeded`, the SHA-256 and size of its file.
     */
    #[Response(200, 'The export', type: 'BundleExportData')]
    public function show(Request $request, string $code, string $export): BundleExportData
    {
        $access = IncidentAccess::requireHuman($this->principal($request), $code, Role::Lead);

        return BundleExportData::of($this->exports->find($access->incident, $export));
    }

    /**
     * The bundle, with its SHA-256 in `X-Export-SHA256`. 409 until the export has succeeded.
     */
    #[Response(200, 'The file')]
    #[Response(409, 'The export has not succeeded')]
    public function download(Request $request, string $code, string $export): HttpResponse
    {
        $access = IncidentAccess::requireHuman($this->principal($request), $code, Role::Lead);
        $item = $this->exports->find($access->incident, $export);
        $content = $this->exports->content($item);

        return response($content, 200, [
            'Content-Type' => 'application/json',
            'Content-Disposition' => "attachment; filename=\"{$access->incident->code}-bundle.json\"",
            'X-Export-SHA256' => (string) $item->sha256,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
