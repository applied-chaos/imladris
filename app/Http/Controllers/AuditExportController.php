<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\AuditEntryData;
use App\Data\AuditExportPage;
use App\Http\Access\RequiresAdmin;
use App\Http\Api\CursorPage;
use App\Http\Requests\AuditExportRequest;
use App\Incidents\Incident;
use App\Records\AuditAction;
use App\Records\AuditContent;
use App\Records\AuditEntity;
use App\Records\AuditEntry;
use App\Records\AuditTrail;
use Dedoc\Scramble\Attributes\Response;

final class AuditExportController extends Controller
{
    /**
     * Export an Incident's audit history as JSON (Administrator only), oldest first, with sub-incidents unless `?descendants=false`; page with `?cursor=`.
     * Restricted Evidence the exporter may not read shows references only (`content_withheld`); the first page records the export itself.
     */
    #[Response(200, 'A page of audit entries', type: 'AuditExportPage')]
    #[Response(403, 'Requires an Administrator')]
    #[Response(404, 'No such Incident')]
    #[RequiresAdmin]
    public function __invoke(AuditExportRequest $request, string $incident): AuditExportPage
    {
        $found = Incident::findByIdOrReference($incident) ?? abort(404);
        $page = CursorPage::of(
            AuditEntry::exportOf($found, $request->descendants()),
            $request,
            static fn (AuditEntry $entry): AuditEntry => $entry,
        );
        $references = AuditEntry::incidentReferences($page['data']);
        $withheld = AuditContent::withheld($this->principal($request), array_values(array_filter($references)));
        $entries = array_map(static fn (AuditEntry $entry): AuditEntryData => AuditEntryData::fromEntry($entry, $references[$entry->sequence] ?? null, isset($withheld[$references[$entry->sequence] ?? ''])), $page['data']);

        if ($request->query('cursor') === null) {
            AuditTrail::append(AuditEntity::Incidents, $found->id, AuditAction::Exported, $this->principal($request)->id, null, null);
        }

        return new AuditExportPage($entries, $page['next_cursor']);
    }
}
