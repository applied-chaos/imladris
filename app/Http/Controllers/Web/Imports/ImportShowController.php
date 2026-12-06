<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Imports;

use App\Data\ImportPageData;
use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Imports\ImportPresenter;
use App\Imports\Imports;
use App\Incidents\Role;
use App\Web\Capabilities;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ImportShowController extends Controller
{
    public function __construct(private readonly Imports $imports, private readonly ImportPresenter $presenter) {}

    #[RequiresRole(Role::Viewer)]
    public function __invoke(Request $request, string $code, string $import): Response
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $caps = Capabilities::of($access, $principal);
        $record = $this->imports->find($access->incident, $import);
        $person = $caps->writeAsPerson();

        return Inertia::render('Imports/Show', ['page' => new ImportPageData(
            $this->presenter->imports([$record])[0],
            $person,
            $person && ($access->role === Role::Lead || $record->author_id === $principal->id),
            $caps->manage(),
            $person,
        )]);
    }
}
