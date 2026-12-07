<?php

declare(strict_types=1);

namespace App\Evidence;

use App\Data\CustodyEntryData;
use App\Data\EvidenceData;
use App\Data\RestrictedEvidenceData;
use App\Filters\FilterException;
use App\Incidents\Incident;
use App\Incidents\IncidentMember;
use App\Incidents\Role;
use App\Models\Principal;
use App\Records\Markings;
use App\Tags\Tags;
use Illuminate\Database\Eloquent\Builder;

/** Presents items to one member: in full when they may see the content, as a hash-only stub when not. */
final class EvidenceViews
{
    public const RELATIONS = ['collector', 'supersedes', 'supersededBy', 'redactedFrom', 'redactedCopies'];

    /**
     * @return list<EvidenceData|RestrictedEvidenceData>
     *
     * @throws FilterException
     */
    public static function list(Incident $incident, Principal $viewer, Role $role, string $filter): array
    {
        return self::for($incident, $viewer, $role, self::listQuery($incident, $viewer, $filter)->get());
    }

    /**
     * @return Builder<Evidence> newest first
     *
     * @throws FilterException
     */
    public static function listQuery(Incident $incident, Principal $viewer, string $filter): Builder
    {
        $query = Evidence::query()->where('incident_id', $incident->id)->with(self::RELATIONS);
        EvidenceFilters::registry($viewer)->apply($query, $filter);

        return $query->orderByDesc('created_at')->orderByDesc('code');
    }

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
        $tags = (new Tags)->forRecords($items);
        $views = [];
        foreach ($items as $item) {
            $rows = $named[$item->id] ?? [];
            $names = array_map(static fn (NamedMember $m): string => $m->principal->username, $rows);
            sort($names);
            $mayRead = $rows === [] || in_array($viewer->id, array_map(static fn (NamedMember $m): string => $m->principal_id, $rows), true);
            $views[] = $mayRead
                ? EvidenceData::fromEvidence($item, $names, $marks[$item->id], $tags[$item->id] ?? [])
                : RestrictedEvidenceData::fromEvidence($item, $leads, $role === Role::Lead ? $names : []);
        }

        return $views;
    }

    /**
     * The Chain of Custody as this member may read it, oldest first. Members not named on a Restricted item see only
     * `collected`, `redaction_created` (without who or what) and `restriction_changed`; `number` keeps its true position.
     *
     * @return list<CustodyEntryData>
     */
    public static function custody(Evidence $item, Principal $viewer): array
    {
        $visible = EvidenceAccess::mayRead($item, $viewer);
        $number = 0;
        $entries = [];
        foreach ($item->custody()->with('by')->get() as $entry) {
            $number++;
            $data = CustodyEntryData::fromEntry($entry, $number);
            if ($visible || $entry->action === CustodyAction::RestrictionChanged) {
                $entries[] = $data;
            } elseif (in_array($entry->action, [CustodyAction::Collected, CustodyAction::RedactionCreated], true)) {
                $entries[] = $data->withoutDetail();
            }
        }

        return $entries;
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
