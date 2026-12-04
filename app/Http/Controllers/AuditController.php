<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\AuditEntryData;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Records\AuditEntry;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\Request;

final class AuditController extends Controller
{
    /**
     * An Incident's audit log, newest first.
     *
     * @return list<AuditEntryData>
     */
    #[Response(200, 'Audit entries in descending sequence', type: 'list<AuditEntryData>')]
    public function index(Request $request, string $code): array
    {
        $access = IncidentAccess::require($this->principal($request), $code, Role::Viewer);
        $request->validate(['limit' => ['sometimes', 'integer', 'min:1', 'max:1000']]);
        $limit = $request->integer('limit', 200);

        return array_values(AuditEntry::query()->with('author')
            ->where('incident_id', $access->incident->id)
            ->orderByDesc('sequence')->limit($limit)->get()
            ->map(static fn (AuditEntry $entry): AuditEntryData => new AuditEntryData(
                $entry->sequence,
                $entry->occurred_at->toIso8601String(),
                $entry->author->username,
                $entry->entity_type,
                $entry->action,
                $entry->before,
                $entry->after,
            ))->all());
    }
}
