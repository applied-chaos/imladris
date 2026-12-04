<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\ImportData;
use App\Data\ImportResultData;
use App\Imports\BundleReader;
use App\Imports\Import;
use App\Imports\ImportPresenter;
use App\Imports\ImportRunStatus;
use App\Imports\Imports;
use App\Imports\InvalidBundle;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class ImportController extends Controller
{
    public function __construct(private readonly Imports $imports, private readonly ImportPresenter $presenter) {}

    /**
     * The JSON Schema of the current Import Bundle (v2), for parsers and Agents to validate against before sending.
     *
     * @return array<string, mixed>
     */
    #[Response(200, 'The Import Bundle JSON Schema', type: 'array<string, mixed>')]
    public function schema(): array
    {
        $schema = json_decode(BundleReader::schemaText(), true, 512, JSON_THROW_ON_ERROR);
        assert(is_array($schema));

        /** @var array<string, mixed> $schema */
        return $schema;
    }

    /**
     * Load an Import Bundle (JSON, or NDJSON with the header on the first line) as one Import, all or nothing. Records match by natural key, so the same material again changes nothing, and the same bytes again return the earlier Import. Small bundles are applied in the request (201); large ones are queued (202) and validated by a worker: poll the Import until `status` is `succeeded` or `failed`. An Agent's claims land `proposed` and may only set markings stricter than the Incident default (ADR 0005, 0019).
     */
    #[Response(201, 'Applied', type: 'ImportResultData')]
    #[Response(200, 'This exact bundle is already loaded or queued; nothing changed', type: 'ImportResultData')]
    #[Response(202, 'Queued for validation; poll the Import', type: 'ImportResultData')]
    public function store(Request $request, string $code): JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Analyst);
        $max = (int) config('imports.max_bytes');
        if ((int) $request->header('Content-Length') > $max) {
            throw new HttpException(413, 'The bundle is larger than '.intdiv($max, 1024 * 1024).' MiB; split it into several');
        }
        $raw = $request->getContent();
        if (strlen($raw) > $max) {
            throw new HttpException(413, 'The bundle is larger than '.intdiv($max, 1024 * 1024).' MiB; split it into several');
        }

        try {
            $submission = $this->imports->submit($access->incident, $principal, $raw, $request->header('Content-Type'));
        } catch (InvalidBundle $invalid) {
            throw ValidationException::withMessages(['bundle' => $invalid->problems]);
        }
        $status = match (true) {
            $submission->alreadyImported => 200,
            $submission->import->status === ImportRunStatus::Queued => 202,
            default => 201,
        };

        return response()->json(new ImportResultData($this->presenter->imports([$submission->import])[0], $submission->alreadyImported), $status);
    }

    /**
     * An Incident's Imports, newest first.
     *
     * @return list<ImportData>
     */
    #[Response(200, 'Imports', type: 'list<ImportData>')]
    public function index(Request $request, string $code): array
    {
        $access = IncidentAccess::require($this->principal($request), $code, Role::Viewer);
        $imports = Import::query()->where('incident_id', $access->incident->id)->orderByDesc('created_at')->orderByDesc('code')->get();

        return $this->presenter->imports(array_values($imports->all()));
    }

    /**
     * One Import: Author, source, bundle hash, status, counts by record type and validation warnings.
     */
    #[Response(200, 'The Import', type: 'ImportData')]
    public function show(Request $request, string $code, string $import): ImportData
    {
        $access = IncidentAccess::require($this->principal($request), $code, Role::Viewer);

        return $this->presenter->imports([$this->imports->find($access->incident, $import)])[0];
    }
}
