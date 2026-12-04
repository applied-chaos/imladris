<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\AuditEntryData;
use App\Evidence\EvidenceAccess;
use App\Evidence\NamedMember;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Records\AuditEntry;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\Request;

final class AuditController extends Controller
{
    /**
     * An Incident's audit log, newest first; with `after`, the entries past that sequence, oldest first (for clients catching up after a reconnect).
     *
     * @return list<AuditEntryData>
     */
    #[Response(200, 'Audit entries in descending sequence, or ascending when `after` is given', type: 'list<AuditEntryData>')]
    public function index(Request $request, string $code): array
    {
        $access = IncidentAccess::require($this->principal($request), $code, Role::Viewer);
        $request->validate(['limit' => ['sometimes', 'integer', 'min:1', 'max:1000'], 'after' => ['sometimes', 'integer', 'min:0']]);
        $limit = $request->integer('limit', 200);

        $query = AuditEntry::query()->with('author')->where('incident_id', $access->incident->id);
        $query = $request->has('after')
            ? $query->where('sequence', '>', $request->integer('after'))->orderBy('sequence')
            : $query->orderByDesc('sequence');

        $principal = $this->principal($request);
        $entries = $query->limit($limit)->get();
        $hidden = $this->hiddenEvidence(array_values($entries->all()), $principal->id);
        $isLead = $access->role === Role::Lead;

        $out = [];
        foreach ($entries as $entry) {
            if ($entry->entity_type === (new NamedMember)->getTable()) {
                if (! $isLead) {
                    continue;
                }
                $out[] = $this->data($entry, $entry->before, $entry->after);

                continue;
            }
            if ($entry->entity_type === 'citations' && in_array(self::evidenceOf($entry), $hidden, true)) {
                $out[] = $this->data($entry, self::withoutQuote($entry->before), self::withoutQuote($entry->after));

                continue;
            }
            $masked = $entry->entity_type === 'evidence' && in_array($entry->entity_id, $hidden, true);
            $out[] = $this->data($entry, $masked ? $this->publicFields($entry->before) : $entry->before, $masked ? $this->publicFields($entry->after) : $entry->after);
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    private function data(AuditEntry $entry, ?array $before, ?array $after): AuditEntryData
    {
        return new AuditEntryData($entry->sequence, $entry->occurred_at->toIso8601String(), $entry->author->username, $entry->entity_type, $entry->action, $before, $after);
    }

    /**
     * Restricted items the viewer is not named on: their audit snapshots would otherwise carry the title and description.
     *
     * @param  list<AuditEntry>  $entries
     * @return list<string>
     */
    private function hiddenEvidence(array $entries, string $viewerId): array
    {
        $ids = array_values(array_unique(array_filter(array_map(
            static fn (AuditEntry $e): string => $e->entity_type === 'evidence' ? $e->entity_id : ($e->entity_type === 'citations' ? self::evidenceOf($e) : ''),
            $entries,
        ))));
        $hidden = [];
        foreach (EvidenceAccess::named($ids) as $evidenceId => $rows) {
            if (! in_array($viewerId, array_map(static fn (NamedMember $m): string => $m->principal_id, $rows), true)) {
                $hidden[] = $evidenceId;
            }
        }

        return $hidden;
    }

    private static function evidenceOf(AuditEntry $entry): string
    {
        $id = ($entry->after ?? $entry->before ?? [])['evidence_id'] ?? null;

        return is_string($id) ? $id : '';
    }

    /**
     * A Citation's locator and excerpt quote the Restricted Evidence, so they go with it.
     *
     * @param  array<string, mixed>|null  $snapshot
     * @return array<string, mixed>|null
     */
    private static function withoutQuote(?array $snapshot): ?array
    {
        return $snapshot === null ? null : array_diff_key($snapshot, ['locator' => 0, 'excerpt' => 0]);
    }

    /**
     * @param  array<string, mixed>|null  $snapshot
     * @return array<string, mixed>|null
     */
    private function publicFields(?array $snapshot): ?array
    {
        return $snapshot === null ? null : array_intersect_key($snapshot, array_flip(['id', 'incident_id', 'code', 'sha256', 'size_bytes', 'status', 'collected_at', 'version', 'created_at', 'updated_at', 'deleted_at']));
    }
}
