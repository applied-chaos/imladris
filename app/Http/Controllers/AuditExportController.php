<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\AuditEntryData;
use App\Data\AuditExportPage;
use App\Http\Access\RequiresAdmin;
use App\Http\Api\CursorPage;
use App\Incidents\Incident;
use App\Records\AuditAction;
use App\Records\AuditContent;
use App\Records\AuditEntity;
use App\Records\AuditEntry;
use App\Records\AuditTrail;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\Request;

final class AuditExportController extends Controller
{
    /**
     * Export the audit history of an Incident as JSON (Administrator only): every create, update, tombstone and read
     * recorded for it, its sub-incidents and what they own (Role Grants, Evidence Items and reads, Agent Runs), oldest
     * first, each naming its Incident, who did it and the raw columns before and after (references only for an Incident holding
     * Restricted Evidence the exporter may not read: `content_withheld`). `?descendants=false` limits it
     * to this Incident. Page with `?cursor=`. The first page records the export itself.
     */
    #[Response(200, 'A page of audit entries', type: 'AuditExportPage')]
    #[Response(403, 'Requires an Administrator')]
    #[Response(404, 'No such Incident')]
    #[RequiresAdmin]
    public function __invoke(Request $request, string $incident): AuditExportPage
    {
        $request->validate(['descendants' => ['sometimes', 'in:true,false']]);
        $found = Incident::findByIdOrReference($incident) ?? abort(404);
        $page = CursorPage::of(
            AuditEntry::query()->forIncident($found, $request->query('descendants') !== 'false')->with('author')->orderBy('sequence'),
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
