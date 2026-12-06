<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Access\RequiresRole;
use App\Http\Requests\RecordListRequest;
use App\Incidents\Role;
use App\Records\Listing;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;

final class RecordListController extends Controller
{
    public function __construct(private readonly Listing $listing) {}

    /**
     * Every record of this Incident (Events, Observations, Findings, Indicators, Actions, Relationships, Verdicts,
     * Reference Links, Evidence, Clock Skews), newest first. `filter` takes the shared `field:value` grammar (type, review
     * or state, author, import, tlp, pap, created, updated, tag, highlighted; `-` negates; bare words match code and title);
     * `limit` (default 50) and `offset` page the result and `X-Total-Count` gives the match count. Restricted Evidence the
     * reader is not named on shows its code only.
     */
    #[Response(200, 'A page of records, newest first', type: 'list<RecordRowData>')]
    #[RequiresRole(Role::Viewer)]
    public function __invoke(RecordListRequest $request, string $code): JsonResponse
    {
        $access = $this->access($request);
        $result = $this->listing->page(
            $access->incident,
            $this->principal($request),
            $request->string('filter')->toString(),
            $request->integer('limit', 50),
            $request->integer('offset'),
        );

        return response()->json($result['rows'], 200, ['X-Total-Count' => $result['total']]);
    }
}
