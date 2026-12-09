<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Settings;

use App\Data\PurgeData;
use App\Http\Access\RequiresAdmin;
use App\Http\Api\CursorPage;
use App\Http\Controllers\Controller;
use App\Purges\Purge;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class PurgesController extends Controller
{
    #[RequiresAdmin]
    public function __invoke(Request $request): Response
    {
        $purges = Purge::query()->with('requester')->orderByDesc('requested_at')->orderByDesc('id')->limit(CursorPage::MAX_LIMIT)->get();

        return Inertia::render('Settings/Purges', ['purges' => $purges->map(PurgeData::fromPurge(...))->all()]);
    }
}
