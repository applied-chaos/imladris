<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Evidence;

use App\Data\EvidenceListPageData;
use App\Evidence\EvidenceViews;
use App\Filters\FilterException;
use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Incidents\Role;
use App\Web\Capabilities;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class EvidenceListController extends Controller
{
    #[RequiresRole(Role::Viewer)]
    public function __invoke(Request $request, string $code): Response
    {
        $access = $this->access($request);
        $filter = mb_substr(trim($request->string('filter')->toString()), 0, 1000);
        $error = null;
        try {
            $items = EvidenceViews::list($access->incident, $this->principal($request), $access->role, $filter);
        } catch (FilterException $e) {
            $items = [];
            $error = $e->getMessage();
        }

        return Inertia::render('Evidence/Index', [
            'page' => new EvidenceListPageData($items, Capabilities::of($access, $this->principal($request))->write(), $filter, $error),
        ]);
    }
}
