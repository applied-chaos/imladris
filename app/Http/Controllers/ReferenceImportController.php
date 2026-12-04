<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\ReferenceImportData;
use App\Http\Access\RequiresReferenceEditor;
use App\Http\Requests\ReferenceImportUploadRequest;
use App\ReferenceData\ImportReferenceBundle;
use App\ReferenceData\ImportStatus;
use App\ReferenceData\ReferenceAccess;
use App\ReferenceData\ReferenceImport;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ReferenceImportController extends Controller
{
    /**
     * Queue a STIX 2.1 bundle (MITRE ATT&CK, NVD and similar) for loading into Reference Data (Lead or Admin). Loading is idempotent; each object keeps its source `stix_id`.
     */
    #[Response(202, 'The queued import; poll it until its status is succeeded or failed', type: 'ReferenceImportData')]
    #[RequiresReferenceEditor]
    public function store(ReferenceImportUploadRequest $request): JsonResponse
    {
        $principal = $this->principal($request);
        $file = $request->file('file');
        assert($file instanceof UploadedFile);

        $id = (string) Str::uuid7();
        $path = $file->storeAs('reference-imports', "{$id}.json");
        $import = DB::transaction(function () use ($id, $path, $file, $principal): ReferenceImport {
            $import = ReferenceImport::query()->forceCreate([
                'id' => $id,
                'source' => mb_substr($file->getClientOriginalName(), 0, 255),
                'path' => $path,
                'status' => ImportStatus::Queued,
                'author_id' => $principal->id,
            ]);
            ImportReferenceBundle::dispatch($id)->afterCommit();

            return $import;
        });

        return response()->json(ReferenceImportData::fromImport($import->refresh()), 202);
    }

    #[Response(200, 'The import', type: 'ReferenceImportData')]
    public function show(Request $request, string $id): ReferenceImportData
    {
        ReferenceAccess::requireEditor($this->principal($request));

        return ReferenceImportData::fromImport(ReferenceImport::query()->findOrFail($id));
    }
}
