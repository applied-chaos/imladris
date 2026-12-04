<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Evidence;

use App\Data\EvidenceMemberData;
use App\Data\EvidenceNewPageData;
use App\Evidence\UploadPath;
use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Incidents\Role;
use App\Records\Markings;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class EvidenceNewController extends Controller
{
    #[RequiresRole(Role::Analyst)]
    public function __invoke(Request $request, string $code): Response
    {
        $access = $this->access($request);

        return Inertia::render('Evidence/New', [
            'page' => new EvidenceNewPageData(
                EvidenceMemberData::forIncident($access->incident),
                UploadPath::threshold(),
                Markings::mayLoosen($access->incident, $this->principal($request)),
            ),
        ]);
    }
}
