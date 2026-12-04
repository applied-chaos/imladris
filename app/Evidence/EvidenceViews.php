<?php

declare(strict_types=1);

namespace App\Evidence;

use App\Data\EvidenceData;
use App\Data\RestrictedEvidenceData;
use App\Incidents\Incident;
use App\Incidents\IncidentMember;
use App\Incidents\Role;
use App\Models\Principal;
use App\Records\Markings;

/** Presents items to one member: in full when they may see the content, as a hash-only stub when not. */
final class EvidenceViews
{
    public const RELATIONS = ['collector', 'supersedes', 'supersededBy', 'redactedFrom', 'redactedCopies'];

    /**
     * @param  iterable<Evidence>  $items
     * @return list<EvidenceData|RestrictedEvidenceData>
     */
    public static function for(Incident $incident, Principal $viewer, Role $role, iterable $items): array
    {
        $items = [...$items];
        $named = EvidenceAccess::named(array_values(array_map(static fn (Evidence $e): string => $e->id, $items)));
        $leads = $named === [] ? [] : self::leads($incident);
        $marks = Markings::of($items);
        $views = [];
        foreach ($items as $item) {
            $rows = $named[$item->id] ?? [];
            $names = array_map(static fn (NamedMember $m): string => $m->principal->username, $rows);
            sort($names);
            $mayRead = $rows === [] || in_array($viewer->id, array_map(static fn (NamedMember $m): string => $m->principal_id, $rows), true);
            $views[] = $mayRead
                ? EvidenceData::fromEvidence($item, $names, $marks[$item->id])
                : RestrictedEvidenceData::fromEvidence($item, $leads, $role === Role::Lead ? $names : [], $marks[$item->id]);
        }

        return $views;
    }

    /** @return list<string> */
    private static function leads(Incident $incident): array
    {
        $usernames = IncidentMember::query()->where('incident_id', $incident->id)->where('role', Role::Lead)
            ->with('principal')->get()->map(static fn (IncidentMember $m): string => $m->principal->username)->all();
        sort($usernames);

        return $usernames;
    }
}
