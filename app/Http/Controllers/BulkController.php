<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Bulk\BulkChanges;
use App\Http\Access\RequiresRole;
use App\Http\Requests\BulkCategoryRequest;
use App\Http\Requests\BulkTagRequest;
use App\Incidents\Role;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;

final class BulkController extends Controller
{
    public function __construct(private readonly BulkChanges $bulk) {}

    /**
     * Add or remove one Tag on up to 500 records, chosen by `codes` (any mix of record types; `type` is optional) or, for Observations, by a `filter` in the list grammar with `type: observations`.
     * All or none in one transaction with one audit row per changed record; records already in the target state are skipped.
     * More than 500 matches is a 422 asking to narrow the selection.
     */
    #[Response(200, 'Counts of records selected, changed and skipped', type: 'BulkResultData')]
    #[RequiresRole(Role::Analyst)]
    public function tags(BulkTagRequest $request, string $code): JsonResponse
    {
        $incident = $this->access($request)->incident;
        $principal = $this->principal($request);
        $records = $this->bulk->select($incident, $request->taggable(), $request->codes(), $request->filter(), $principal);

        return response()->json($this->bulk->tag($incident, $records, $request->adding(), $request->name(), $request->colour(), $principal));
    }

    /**
     * Set (or, with null, clear) the Category of up to 500 Events or Observations, selected as for Tags. Every record must
     * be able to take the Category or none changes; those already in it are skipped.
     */
    #[Response(200, 'Counts of records selected, changed and skipped', type: 'BulkResultData')]
    #[RequiresRole(Role::Analyst)]
    public function category(BulkCategoryRequest $request, string $code): JsonResponse
    {
        $incident = $this->access($request)->incident;
        $principal = $this->principal($request);
        $records = $this->bulk->select($incident, $request->taggable(), $request->codes(), $request->filter(), $principal);

        return response()->json($this->bulk->categorise($records, $request->category(), $principal));
    }
}
