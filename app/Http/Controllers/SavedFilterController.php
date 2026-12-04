<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\SavedFilterData;
use App\Data\StaleSavedFilter;
use App\Http\Requests\SavedFilterRequest;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Records\StaleRecord;
use App\Timeline\SavedFilter;
use App\Timeline\SavedFilters;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SavedFilterController extends Controller
{
    public function __construct(private readonly SavedFilters $filters) {}

    /**
     * Saved Timeline filters with their column sets, by name.
     *
     * @return list<SavedFilterData>
     */
    #[Response(200, 'Saved filters', type: 'list<SavedFilterData>')]
    public function index(Request $request, string $code): array
    {
        $access = IncidentAccess::require($this->principal($request), $code, Role::Viewer);

        return array_map($this->filters->view(...), $this->filters->all($access->incident));
    }

    /**
     * Save a filter and column set under a name; names are unique ignoring case (409 otherwise).
     */
    #[Response(201, 'The saved filter', type: 'SavedFilterData')]
    public function store(SavedFilterRequest $request, string $code): JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Analyst);
        $saved = $this->filters->save($access->incident, $request->name(), $request->filter(), $request->columns(), $principal);

        return response()->json($this->filters->view($saved), 201);
    }

    /**
     * Replace a saved filter's name, filters and columns; send the `version` you read.
     */
    #[Response(200, 'The saved filter', type: 'SavedFilterData')]
    #[Response(409, 'Stale version (body carries the current filter) or the name is taken', type: 'StaleSavedFilter')]
    public function update(SavedFilterRequest $request, string $code, string $filter): SavedFilterData|JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Analyst);
        $saved = $this->filters->find($access->incident, $filter);

        try {
            return $this->filters->view($this->filters->replace($saved, $request->integer('version'), $request->name(), $request->filter(), $request->columns(), $principal));
        } catch (StaleRecord $stale) {
            return $this->stale($stale);
        }
    }

    /**
     * Delete a saved filter; it stays in the history. Send `?version=`.
     */
    #[Response(204, 'Deleted')]
    #[Response(409, 'Stale version; the body carries the current filter', type: 'StaleSavedFilter')]
    public function destroy(Request $request, string $code, string $filter): \Illuminate\Http\Response|JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Analyst);
        $request->validate(['version' => ['required', 'integer', 'min:1']]);
        $saved = $this->filters->find($access->incident, $filter);

        try {
            $this->filters->delete($saved, $request->integer('version'), $principal);
        } catch (StaleRecord $stale) {
            return $this->stale($stale);
        }

        return response()->noContent();
    }

    private function stale(StaleRecord $stale): JsonResponse
    {
        $current = $stale->current;
        assert($current instanceof SavedFilter);

        return response()->json(new StaleSavedFilter($stale->getMessage(), $this->filters->view($current)), 409);
    }
}
