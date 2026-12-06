<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\AcceptImportData;
use App\Data\AcceptSkippedData;
use App\Data\ConflictData;
use App\Data\DependentRollbackPreviewData;
use App\Data\ImportData;
use App\Data\ImportRecordData;
use App\Data\ImportRecordsData;
use App\Data\ImportResultData;
use App\Data\ImportRollbackData;
use App\Data\RollbackPlanImportData;
use App\Data\RollbackPreviewData;
use App\Http\Access\RequiresRole;
use App\Http\Requests\ConfirmImportRequest;
use App\Http\Requests\ImportRecordsRequest;
use App\Imports\AcceptRuns;
use App\Imports\BundleReader;
use App\Imports\Import;
use App\Imports\ImportAcceptRun;
use App\Imports\ImportLedger;
use App\Imports\ImportPresenter;
use App\Imports\ImportRecord;
use App\Imports\ImportRunStatus;
use App\Imports\Imports;
use App\Imports\InvalidBundle;
use App\Imports\RollbackImport;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Records\Json;
use App\Records\ReviewState;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class ImportController extends Controller
{
    public function __construct(
        private readonly Imports $imports,
        private readonly ImportPresenter $presenter,
        private readonly ImportLedger $ledger,
        private readonly RollbackImport $rollbacks,
        private readonly AcceptRuns $accepting,
    ) {}

    /**
     * The JSON Schema of the current Import Bundle (v2), for parsers and Agents to validate against before sending.
     *
     * @return array<string, mixed>
     */
    #[Response(200, 'The Import Bundle JSON Schema', type: 'array<string, mixed>')]
    public function schema(): array
    {
        return Json::object(json_decode(BundleReader::schemaText(), true, 512, JSON_THROW_ON_ERROR)) ?? [];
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
        $max = Imports::maxBytes();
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

    /**
     * The records an Import created or matched, tombstoned ones included, with the filters the review screen needs.
     */
    #[Response(200, 'The records', type: 'ImportRecordsData')]
    #[RequiresRole(Role::Viewer)]
    public function records(ImportRecordsRequest $request, string $code, string $import): ImportRecordsData
    {
        $access = $this->access($request);
        $batch = $this->imports->find($access->incident, $import);
        $rows = $this->ledger->rows([$batch->id]);
        $states = $this->ledger->states($rows);
        $gone = $this->ledger->tombstoned($rows);
        $picked = $rows->filter(fn (ImportRecord $r): bool => ! ($request->has('type') && $r->record_type->value !== $request->string('type')->toString())
            && ! ($request->has('review_state') && ($states[$r->record_id] ?? null)?->value !== $request->string('review_state')->toString())
            && ! ($request->boolean('warnings_only') && $r->warnings === [])
            && ! ($request->has('warning') && ! in_array($request->string('warning')->toString(), $r->warnings, true)))->values();
        $page = $picked->slice($request->integer('offset'), $request->integer('limit', 100));
        $text = $this->ledger->describe($page);

        return new ImportRecordsData($picked->count(), array_values($page->map(static fn (ImportRecord $r): ImportRecordData => new ImportRecordData(
            $r->code,
            $r->record_type,
            $text[$r->record_id] ?? '',
            $r->outcome,
            $r->warnings,
            $states[$r->record_id] ?? ReviewState::Accepted,
            isset($gone[$r->record_id]),
        ))->all()));
    }

    /**
     * What a rollback would tombstone, and the claims by others that depend on it. With `with_dependents=1`, the Imports that depend
     * on this one as well, newest first with their counts, and the claims that block rolling them back together (ADR 0039).
     */
    #[Response(200, 'The preview; with `with_dependents=1`, the preview of the Import with its dependent Imports', type: 'RollbackPreviewData|DependentRollbackPreviewData')]
    public function preview(Request $request, string $code, string $import): RollbackPreviewData|DependentRollbackPreviewData
    {
        $access = IncidentAccess::require($this->principal($request), $code, Role::Viewer);
        $batch = $this->imports->find($access->incident, $import);
        if ($request->boolean('with_dependents')) {
            $plan = $this->rollbacks->plan($access->incident, $batch);
            $imports = array_map(static fn (array $p): RollbackPlanImportData => new RollbackPlanImportData(
                $p['import']->code,
                $p['import']->source,
                $p['import']->author->username,
                $p['import']->author->kind->value,
                $p['counts'],
                $p['total'],
            ), $plan['imports']);

            return new DependentRollbackPreviewData($batch->code, $imports, array_sum(array_map(static fn (RollbackPlanImportData $i): int => $i->total, $imports)), $plan['blockers']);
        }
        $plan = $this->rollbacks->preview($access->incident, $batch);

        return new RollbackPreviewData($batch->code, $plan['counts'], $plan['total'], $plan['dependents']);
    }

    /**
     * Tombstone every record the Import created, in one step; type the Import code in `confirm`. Nothing is deleted and each record can be restored on its own. Evidence is left in place (ADR 0020). A Lead or the person who made the Import may do this.
     *
     * With `with_dependents: true` (a Lead only), the Imports that depend on it are rolled back too, newest first, at one time, as one audited operation (ADR 0039); 409 names the claims by others that still rest on them.
     */
    #[Response(200, 'The rolled-back Import; with `with_dependents`, every Import rolled back, newest first', type: 'ImportData|ImportRollbackData')]
    #[Response(409, 'Already rolled back, or claims no Import in the set created rest on it (`codes` names them)', type: ConflictData::class)]
    #[RequiresRole(Role::Analyst, human: true)]
    public function rollback(ConfirmImportRequest $request, string $code, string $import): JsonResponse
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $batch = $this->imports->find($access->incident, $import);
        if ($request->boolean('with_dependents')) {
            if ($access->role !== Role::Lead) {
                throw new AccessDeniedHttpException('Only a Lead can roll back an Import with the Imports that depend on it');
            }
            $done = $this->rollbacks->rollbackWithDependents($access->incident, $batch, $principal);
            $rows = Import::query()->where('rollback_id', $done->id)->get()->keyBy('code');
            $imports = array_map(static fn (string $c): Import => $rows->get($c) ?? throw new NotFoundHttpException($c), $done->import_codes);

            return response()->json(new ImportRollbackData($done->root_code, $done->rolled_back_at->toIso8601String(), $principal->username, $this->presenter->imports($imports)));
        }
        if ($access->role !== Role::Lead && $batch->author_id !== $principal->id) {
            throw new AccessDeniedHttpException("Only a Lead or the Import's own Author can roll it back");
        }

        return response()->json($this->presenter->imports([$this->rollbacks->rollback($batch, $principal)])[0]);
    }

    /**
     * Bring one rolled-back record back with its Citations and links. Restore Observations before the claims that use them.
     */
    #[Response(200, 'The restored record', type: 'ImportRecordData')]
    public function restore(Request $request, string $code, string $import, string $record): JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::requireHuman($principal, $code, Role::Analyst);
        $batch = $this->imports->find($access->incident, $import);
        $row = $this->rollbacks->restore($access->incident, $batch, $record, $principal);
        $rows = new Collection([$row]);

        return response()->json(new ImportRecordData($row->code, $row->record_type, $this->ledger->describe($rows)[$row->record_id] ?? '', $row->outcome, $row->warnings, $this->ledger->states($rows)[$row->record_id] ?? ReviewState::Accepted, false));
    }

    /**
     * Accept every proposed claim the Import created that is Supported; leave the rest proposed and say why. A large Import is queued: poll `GET .../accept`. A second request while one runs returns it.
     */
    #[Response(200, 'What was accepted and what was left', type: 'AcceptImportData')]
    #[Response(202, 'The accept is queued or running; poll for the outcome', type: 'AcceptImportData')]
    public function accept(Request $request, string $code, string $import): JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::requireReviewer($principal, $code);
        $run = $this->accepting->start($access->incident, $this->imports->find($access->incident, $import), $principal);

        return $this->acceptRun($run);
    }

    /**
     * The latest accept of the Import: status, claims accepted so far and, once finished, what was left.
     */
    #[Response(200, 'The latest accept run', type: 'AcceptImportData')]
    public function acceptStatus(Request $request, string $code, string $import): JsonResponse
    {
        $access = IncidentAccess::requireReviewer($this->principal($request), $code);
        $run = $this->accepting->latest($this->imports->find($access->incident, $import)) ?? throw new NotFoundHttpException('No accept has been requested');

        return response()->json($this->acceptData($run));
    }

    private function acceptRun(ImportAcceptRun $run): JsonResponse
    {
        return response()->json($this->acceptData($run), $run->status->finished() ? 200 : 202);
    }

    private function acceptData(ImportAcceptRun $run): AcceptImportData
    {
        return new AcceptImportData(
            $run->status,
            $run->total,
            $run->done,
            $run->accepted,
            array_map(static fn (array $s): AcceptSkippedData => new AcceptSkippedData($s['code'], $s['reason']), $run->skipped),
            $run->problems,
        );
    }
}
