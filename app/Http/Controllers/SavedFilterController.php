<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\SavedFilterData;
use App\Data\StaleSavedFilter;
use App\Filters\FilterException;
use App\Filters\FilterList;
use App\Http\Access\RequiresRole;
use App\Http\Requests\SavedFilterRequest;
use App\Http\Requests\VersionRequest;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Models\Principal;
use App\Timeline\SavedFilters;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class SavedFilterController extends Controller
{
    public function __construct(private readonly SavedFilters $filters) {}

    /**
     * Saved filters of one list, by name. `/filters` needs `?list=`; `/timeline/filters` is the Timeline's.
     *
     * @return list<SavedFilterData>
     */
    #[Response(200, 'Saved filters', type: 'list<SavedFilterData>')]
    public function index(Request $request, string $code): array
    {
        $access = IncidentAccess::require($this->principal($request), $code, Role::Viewer);
        $list = $request->routeIs('api.timeline.filters.*')
            ? FilterList::Timeline
            : $this->requiredList($request);

        return array_map($this->filters->view(...), $this->filters->all($access->incident, $list));
    }

    /**
     * Save a filter under a name for a list: the Timeline takes `filters` and `columns`, every other list a `query` in the
     * list's filter grammar (422 on `query` when it does not parse). Names are unique ignoring case per list (409).
     */
    #[Response(201, 'The saved filter', type: 'SavedFilterData')]
    #[RequiresRole(Role::Analyst)]
    public function store(SavedFilterRequest $request, string $code): JsonResponse
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $saved = $this->guard(fn () => $this->filters->save($access->incident, $request->list(), $request->name(), $request->filter(), $request->grammar(), $request->columns(), $principal), $request, $principal);

        return response()->json($this->filters->view($saved), 201);
    }

    /**
     * Replace a saved filter's name, filters or query, and columns (its list stays); send the `version` you read.
     */
    #[Response(200, 'The saved filter', type: 'SavedFilterData')]
    #[Response(409, 'Stale version (body carries the current filter) or the name is taken', type: StaleSavedFilter::class)]
    #[RequiresRole(Role::Analyst)]
    public function update(SavedFilterRequest $request, string $code, string $filter): SavedFilterData
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $saved = $this->filters->find($access->incident, $filter);

        $replaced = $this->guard(fn () => $this->filters->replace($saved, $request->integer('version'), $request->name(), $request->filter(), $request->grammar(), $request->columns(), $principal), $request, $principal);

        return $this->filters->view($replaced);
    }

    /**
     * Delete a saved filter; it stays in the history. Send `?version=`.
     */
    #[Response(204, 'Deleted')]
    #[Response(409, 'Stale version; the body carries the current filter', type: StaleSavedFilter::class)]
    #[RequiresRole(Role::Analyst)]
    public function destroy(VersionRequest $request, string $code, string $filter): \Illuminate\Http\Response
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $saved = $this->filters->find($access->incident, $filter);

        $this->filters->delete($saved, $request->integer('version'), $principal);

        return response()->noContent();
    }

    /**
     * Checks a grammar query against its list's registry before anything is written.
     *
     * @template T
     *
     * @param  \Closure(): T  $write
     * @return T
     *
     * @throws ValidationException
     */
    private function guard(\Closure $write, SavedFilterRequest $request, Principal $principal): mixed
    {
        $query = $request->grammar();
        if ($query !== null) {
            try {
                $request->list()->check($query, $principal);
            } catch (FilterException $e) {
                throw ValidationException::withMessages(['query' => [$e->getMessage()]]);
            }
        }

        return $write();
    }

    private function requiredList(Request $request): FilterList
    {
        $request->validate(['list' => ['required', Rule::enum(FilterList::class)]]);

        return FilterList::from($request->string('list')->toString());
    }
}
