<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Actions;

use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Incidents\Role;
use App\Web\ActionPages;
use App\Web\Capabilities;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** New and Edit Course of Action; a closed Incident sends the writer back to the list, which is read-only. */
final class ActionFormController extends Controller
{
    #[RequiresRole(Role::Analyst)]
    public function create(Request $request, string $code, ActionPages $pages): Response|RedirectResponse
    {
        return $this->render($request, $code, null, $pages);
    }

    #[RequiresRole(Role::Analyst)]
    public function edit(Request $request, string $code, string $action, ActionPages $pages): Response|RedirectResponse
    {
        return $this->render($request, $code, $action, $pages);
    }

    private function render(Request $request, string $code, ?string $action, ActionPages $pages): Response|RedirectResponse
    {
        $access = $this->access($request);
        $principal = $this->principal($request);
        if (! Capabilities::of($access, $principal)->write()) {
            return redirect("/incidents/{$code}/actions");
        }
        $target = $request->query('target');
        $relation = $request->query('relation');

        return Inertia::render('Actions/Form', ['page' => $pages->form($access, $principal, $action, is_string($target) ? $target : null, is_string($relation) ? $relation : null)]);
    }
}
