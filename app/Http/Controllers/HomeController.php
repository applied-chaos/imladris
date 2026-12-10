<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Incidents\Incident;
use App\Incidents\IncidentNavigation;
use App\Models\Principal;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class HomeController extends Controller
{
    /** Each listed Incident costs a few review-state queries, so the list stays short; `/incidents` has them all. */
    public const int LIMIT = 20;

    public function __invoke(Request $request): Response
    {
        /** @var Principal $viewer */
        $viewer = $request->user();
        $incidents = Incident::query()->visibleTo($viewer)
            ->orderByDesc('updated_at')->orderByDesc('reference_number')
            ->limit(self::LIMIT)->get()->all();

        return Inertia::render('Home', [
            'incidents' => IncidentNavigation::home($viewer, array_values($incidents)),
            'total' => Incident::query()->visibleTo($viewer)->count(),
        ]);
    }
}
