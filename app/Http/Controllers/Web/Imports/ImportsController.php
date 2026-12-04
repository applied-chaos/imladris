<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Imports;

use App\Data\ImportsPageData;
use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Imports\Import;
use App\Imports\ImportPresenter;
use App\Imports\Imports;
use App\Incidents\Role;
use App\Models\PrincipalKind;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ImportsController extends Controller
{
    public function __construct(private readonly Imports $imports, private readonly ImportPresenter $presenter) {}

    #[RequiresRole(Role::Viewer)]
    public function __invoke(Request $request, string $code, ?string $import = null): Response
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $person = $principal->kind === PrincipalKind::Human;
        $analyst = $access->role->atLeast(Role::Analyst);

        $rows = array_values(Import::query()->where('incident_id', $access->incident->id)->orderByDesc('created_at')->orderByDesc('code')->get()->all());
        $selected = $import === null ? null : $this->imports->find($access->incident, $import);
        $list = $this->presenter->imports($rows);
        $detail = $selected === null ? null : $this->presenter->imports([$selected])[0];

        return Inertia::render('Imports/Index', ['imports' => new ImportsPageData(
            $list,
            $detail,
            $analyst,
            $person && $analyst,
            $person && $analyst && $selected !== null && ($access->role === Role::Lead || $selected->author_id === $principal->id),
            $person && $analyst,
        )]);
    }
}
