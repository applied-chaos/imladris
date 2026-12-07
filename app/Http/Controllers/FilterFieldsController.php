<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\FilterFieldsData;
use App\Filters\FieldDescriptions;
use App\Filters\FilterList;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class FilterFieldsController extends Controller
{
    /**
     * The fields a list's filter grammar understands (`?list=`, not `timeline`), with values to pick from where they are
     * known: enum values, and this Incident's Tags, members, Imports and Categories.
     */
    #[Response(200, 'The list\'s filter fields', type: FilterFieldsData::class)]
    public function __invoke(Request $request, string $code, FieldDescriptions $descriptions): FilterFieldsData
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Viewer);
        $request->validate(['list' => ['required', Rule::enum(FilterList::class)->except([FilterList::Timeline])]]);

        return $descriptions->describe(FilterList::from($request->string('list')->toString()), $access->incident, $principal);
    }
}
