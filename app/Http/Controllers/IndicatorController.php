<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\IndicatorDetailData;
use App\Data\IndicatorListData;
use App\Data\StaleIndicator;
use App\Filters\FilterException;
use App\Http\Access\RequiresRole;
use App\Http\Requests\IndicatorListRequest;
use App\Http\Requests\StoreIndicatorRequest;
use App\Http\Requests\UpdateIndicatorRequest;
use App\Http\Requests\VersionRequest;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Indicators\Indicators;
use App\Indicators\IndicatorViews;
use App\Indicators\PatternType;
use App\Indicators\Validity;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class IndicatorController extends Controller
{
    public function __construct(private readonly Indicators $indicators, private readonly IndicatorViews $views) {}

    /**
     * An Incident's Indicators in code order, with counts of current and expired ones. Filter with `pattern_type` and `valid` (current or expired; expired means `valid_until` has passed), or `filter` in the shared `field:value` grammar (pattern_type, valid, state, author, tag, category, highlighted; `-` negates; bare words search code, name and pattern).
     */
    #[Response(200, 'Indicators and counts', type: 'IndicatorListData')]
    #[RequiresRole(Role::Viewer)]
    public function index(IndicatorListRequest $request, string $code): IndicatorListData
    {
        $access = $this->access($request);

        try {
            return $this->views->list($access->incident, $request->enum('pattern_type', PatternType::class), $request->enum('valid', Validity::class), $request->string('filter')->toString());
        } catch (FilterException $e) {
            throw $e->toValidation();
        }
    }

    /**
     * Record detection content built on what the Incident found. `pattern` is checked for its `pattern_type` (STIX 2.1 patterns are parsed and stored in canonical form; a 422 on `pattern` carries the parser's message and column); `pattern_type` and `pattern` cannot change afterwards. `links` are `{relation: based-on|indicates, code}`: `based-on` names Observations of this Incident, `indicates` a Threat Actor Observation or an Attack Pattern, Intrusion Set, Malware or Tool in Reference Data. One live Indicator per pattern (409 names the holder). Agents' Indicators start `proposed`; accepting one needs Support from Citations.
     */
    #[Response(201, 'The Indicator', type: 'IndicatorDetailData')]
    #[RequiresRole(Role::Analyst)]
    public function store(StoreIndicatorRequest $request, string $code): JsonResponse
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $indicator = $this->indicators->record($access->incident, $request->indicator(), $principal);

        return response()->json($this->views->detail($access->incident, $indicator, $principal), 201);
    }

    /**
     * An Indicator with its links, Citations and the Findings citing it.
     */
    #[Response(200, 'The Indicator', type: 'IndicatorDetailData')]
    public function show(Request $request, string $code, string $indicator): IndicatorDetailData
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Viewer);

        return $this->views->detail($access->incident, $this->indicators->find($access->incident, $indicator), $principal);
    }

    /**
     * Change an Indicator; send the `version` you read. `links` replaces the list. `pattern` and `pattern_type` are refused (422): a new rule is a new Indicator.
     */
    #[Response(200, 'The updated Indicator', type: 'IndicatorDetailData')]
    #[Response(409, 'Stale version; the body carries the current Indicator', type: StaleIndicator::class)]
    #[RequiresRole(Role::Analyst)]
    public function update(UpdateIndicatorRequest $request, string $code, string $indicator): IndicatorDetailData
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $item = $this->indicators->find($access->incident, $indicator);

        $changed = $this->indicators->edit($item, $request->integer('version'), $request->columns(), $request->links(), $principal);

        return $this->views->detail($access->incident, $changed, $principal);
    }

    /**
     * Remove an Indicator recorded in error; it, its links and Citations stay in the history. Send `?version=`. Refused while a Finding cites it.
     */
    #[Response(204, 'Removed')]
    #[Response(409, 'Stale version (body carries the current Indicator) or cited by a Finding', type: StaleIndicator::class)]
    #[RequiresRole(Role::Analyst)]
    public function destroy(VersionRequest $request, string $code, string $indicator): \Illuminate\Http\Response
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $item = $this->indicators->find($access->incident, $indicator);

        $this->indicators->delete($item, $request->integer('version'), $principal);

        return response()->noContent();
    }
}
