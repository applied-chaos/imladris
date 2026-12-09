<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\AuditEntryData;
use App\Data\AuditExportPage;
use App\Http\Access\RequiresAdmin;
use App\Http\Api\CursorPage;
use App\Incidents\Incident;
use App\Records\AuditEntry;
use App\Records\AuditTrail;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\Request;

final class AuditExportController extends Controller
{
    /**
     * Export the audit history of an Incident as JSON (Administrator only): every create, update, tombstone and read
     * recorded for it and for what it owns (its Role Grants, Evidence Items and Evidence reads), oldest first, who did
     * it and the raw columns before and after. Page with `?cursor=`. The first page records the export itself.
     */
    #[Response(200, 'A page of audit entries', type: 'AuditExportPage')]
    #[Response(403, 'Requires an Administrator')]
    #[Response(404, 'No such Incident')]
    #[RequiresAdmin]
    public function __invoke(Request $request, string $incident): AuditExportPage
    {
        $found = Incident::findByIdOrReference($incident) ?? abort(404);
        $page = CursorPage::of(
            AuditEntry::query()->forIncident($found)->with('author')->orderBy('sequence'),
            $request,
            AuditEntryData::fromEntry(...),
        );

        if ($request->query('cursor') === null) {
            AuditTrail::append('incidents', $found->id, 'exported', $this->principal($request)->id, null, null);
        }

        return new AuditExportPage($page['data'], $page['next_cursor']);
    }
}
