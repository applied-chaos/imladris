<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\NvdFeedData;
use App\Data\NvdImportedData;
use App\Data\NvdRunData;
use App\Data\NvdStatusData;
use App\Http\Access\RequiresReferenceEditor;
use App\Http\Requests\NvdImportRequest;
use App\Nvd\NvdFeed;
use App\Nvd\NvdMirrorEntry;
use App\Nvd\NvdMirrorRun;
use App\Nvd\NvdVulnerabilities;
use App\Nvd\RunNvdMirror;
use App\ReferenceData\ImportStatus;
use App\ReferenceData\ReferencePresenter;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class NvdController extends Controller
{
    /**
     * The NVD Mirror: CVEs held, feeds loaded, the last run, and how many Reference items NVD created and updated.
     */
    #[Response(200, 'The Mirror state', type: 'NvdStatusData')]
    public function status(Request $request): NvdStatusData
    {
        $this->principal($request);
        $totals = DB::table('nvd_item_totals')->where('id', 1)->first();
        $last = NvdMirrorRun::query()->latest('created_at')->first();

        return new NvdStatusData(
            NvdMirrorEntry::query()->count(),
            array_values(NvdFeed::query()->orderBy('name')->get()->map(NvdFeedData::fromFeed(...))->all()),
            $last === null ? null : NvdRunData::fromRun($last),
            is_object($totals) && is_numeric($totals->created ?? null) ? (int) $totals->created : 0,
            is_object($totals) && is_numeric($totals->updated ?? null) ? (int) $totals->updated : 0,
        );
    }

    /**
     * Queue a Mirror refresh (Lead or Admin): the `modified` and any changed yearly feeds, then updates to imported items. A refresh already queued or running is returned instead.
     */
    #[Response(202, 'The run; poll the status until it is succeeded or failed', type: 'NvdRunData')]
    #[RequiresReferenceEditor]
    public function refresh(Request $request): JsonResponse
    {
        $principal = $this->principal($request);
        $run = DB::transaction(function () use ($principal): NvdMirrorRun {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['nvd-mirror-run']);
            $held = NvdMirrorRun::inFlight();
            if ($held !== null) {
                return $held;
            }
            $run = NvdMirrorRun::query()->create(['status' => ImportStatus::Queued, 'requested_by' => $principal->id]);
            RunNvdMirror::dispatch($run->id)->afterCommit();

            return $run;
        });

        return response()->json(NvdRunData::fromRun($run), 202);
    }

    /**
     * Import CVEs into Reference Data ahead of need (Lead or Admin), from the Mirror or NVD's API. A CVE that is Rejected or unknown is refused on its own `cves.N`.
     */
    #[Response(200, 'The Vulnerability items', type: 'NvdImportedData')]
    #[RequiresReferenceEditor]
    public function import(NvdImportRequest $request, NvdVulnerabilities $nvd, ReferencePresenter $presenter): JsonResponse
    {
        $items = $nvd->ensure($request->cves(), $this->principal($request));

        return response()->json(new NvdImportedData($presenter->items(array_values($items))));
    }
}
