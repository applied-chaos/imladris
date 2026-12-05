<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Indicators;

use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Incidents\Role;
use App\Web\Capabilities;
use App\Web\IndicatorPages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** New and Edit Indicator; a closed Incident sends the writer back to the list, which is read-only. */
final class IndicatorFormController extends Controller
{
    #[RequiresRole(Role::Analyst)]
    public function create(Request $request, string $code, IndicatorPages $pages): Response|RedirectResponse
    {
        return $this->render($request, $code, null, $pages);
    }

    #[RequiresRole(Role::Analyst)]
    public function edit(Request $request, string $code, string $indicator, IndicatorPages $pages): Response|RedirectResponse
    {
        return $this->render($request, $code, $indicator, $pages);
    }

    private function render(Request $request, string $code, ?string $indicator, IndicatorPages $pages): Response|RedirectResponse
    {
        $access = $this->access($request);
        $principal = $this->principal($request);
        if (! Capabilities::of($access, $principal)->write()) {
            return redirect("/incidents/{$code}/indicators");
        }

        return Inertia::render('Indicators/Form', ['page' => $pages->form($access, $principal, $indicator)]);
    }
}
