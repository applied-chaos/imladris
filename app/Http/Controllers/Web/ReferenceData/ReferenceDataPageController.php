<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\ReferenceData;

use App\Http\Controllers\Controller;
use App\ReferenceData\ReferenceAccess;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Reference Data is shared across Incidents, so the page has no Incident; the lists load through the API. */
final class ReferenceDataPageController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $access = ReferenceAccess::of($this->principal($request));

        return Inertia::render('ReferenceData/Index', ['can_edit' => $access->canEdit, 'can_propose' => $access->canPropose]);
    }
}
