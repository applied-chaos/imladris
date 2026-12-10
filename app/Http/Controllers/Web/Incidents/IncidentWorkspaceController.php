<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Incidents;

use App\Actions\Action;
use App\Actions\ActionListing;
use App\Actions\ActionPresenter;
use App\Actions\ActionVisibility;
use App\Data\ActionPage;
use App\Data\VulnerabilityInstancePage;
use App\Http\Access\RequiresCapability;
use App\Http\Api\CursorPage;
use App\Http\Controllers\Controller;
use App\Incidents\Capability;
use App\Incidents\Incident;
use App\Incidents\Standing;
use App\Incidents\Workspace;
use App\Vulnerabilities\InstancePresenter;
use App\Vulnerabilities\VulnerabilityInstance;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class IncidentWorkspaceController extends Controller
{
    #[RequiresCapability(Capability::IncidentView)]
    public function __invoke(Request $request, string $incident): Response
    {
        $principal = $this->principal($request);
        $on = $this->incident($request);

        return Inertia::render('Incidents/Workspace', [
            'workspace' => Workspace::for($principal, $on),
            'actions' => Standing::of($principal)->can(Capability::ActionRead, $on) ? $this->actions($request, $on) : null,
            'vulnerabilities' => Standing::of($principal)->can(Capability::VulnerabilityRead, $on) ? $this->vulnerabilities($request, $on) : null,
        ]);
    }

    private function vulnerabilities(Request $request, Incident $incident): VulnerabilityInstancePage
    {
        $presenter = InstancePresenter::for($this->principal($request));
        $page = CursorPage::of($presenter->visible($incident)->orderBy('reference_number'), $request, static fn (VulnerabilityInstance $instance): VulnerabilityInstance => $instance);

        return new VulnerabilityInstancePage($presenter->present($page['data']), $page['next_cursor']);
    }

    private function actions(Request $request, Incident $incident): ActionPage
    {
        $presenter = ActionPresenter::for($this->principal($request));
        $page = CursorPage::of(ActionListing::query(ActionVisibility::of($this->principal($request)), $incident), $request, static fn (Action $action): Action => $action);

        return new ActionPage($presenter->current($page['data']), $page['next_cursor']);
    }
}
