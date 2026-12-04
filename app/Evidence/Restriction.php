<?php

declare(strict_types=1);

namespace App\Evidence;

use App\Incidents\Incident;
use App\Incidents\IncidentMember;
use App\Models\Principal;
use App\Models\PrincipalKind;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Changes who is named on an item (ADR 0009). Custody entries never carry the names. */
final class Restriction
{
    /**
     * Restrict to exactly these members, replacing any earlier list.
     *
     * @param  list<string>  $usernames
     */
    public function replace(Incident $incident, Evidence $evidence, Principal $actor, array $usernames): void
    {
        DB::transaction(function () use ($incident, $evidence, $actor, $usernames): void {
            $this->lock($incident);
            $wanted = [];
            foreach ($this->members($incident, $usernames) as $principal) {
                $wanted[$principal->id] = $principal;
            }
            $current = NamedMember::query()->where('evidence_id', $evidence->id)->get();
            $currentIds = $current->map(static fn (NamedMember $m): string => $m->principal_id)->all();

            $changed = false;
            foreach ($current as $row) {
                if (isset($wanted[$row->principal_id])) {
                    unset($wanted[$row->principal_id]);

                    continue;
                }
                $row->tombstone($row->version, $actor);
                $changed = true;
            }
            foreach ($wanted as $principal) {
                $this->name($incident, $evidence, $principal, $actor);
                $changed = true;
            }
            if (! $changed) {
                return;
            }

            $outsiderLead = $currentIds !== [] && ! in_array($actor->id, $currentIds, true);
            $detail = match (true) {
                $outsiderLead && isset($wanted[$actor->id]) => 'A Lead who was not named added themselves.',
                $currentIds !== [] => 'Named members changed.',
                default => 'Restricted to named members.',
            };
            Custody::record($evidence, $actor, CustodyAction::RestrictionChanged, $detail);
        });
    }

    /** Make the content visible to every member again. Lifting an unrestricted item changes nothing. */
    public function lift(Incident $incident, Evidence $evidence, Principal $actor): void
    {
        DB::transaction(function () use ($incident, $evidence, $actor): void {
            $this->lock($incident);
            $rows = NamedMember::query()->where('evidence_id', $evidence->id)->get();
            if ($rows->isEmpty()) {
                return;
            }
            $named = $rows->contains(static fn (NamedMember $m): bool => $m->principal_id === $actor->id);
            foreach ($rows as $row) {
                $row->tombstone($row->version, $actor);
            }
            Custody::record($evidence, $actor, CustodyAction::RestrictionChanged, 'Restriction lifted'.($named ? '' : ' by a Lead who was not named').'.');
        });
    }

    /**
     * Names the uploader and collector as well, so a new item is never out of its own creator's reach.
     *
     * @param  list<string>  $usernames
     */
    public function nameAtCreation(Incident $incident, Evidence $evidence, Principal $uploader, Principal $collector, array $usernames): void
    {
        $people = [$uploader->id => $uploader, $collector->id => $collector];
        foreach ($this->members($incident, $usernames) as $principal) {
            $people[$principal->id] = $principal;
        }
        foreach ($people as $principal) {
            $this->name($incident, $evidence, $principal, $uploader);
        }
    }

    /**
     * A leaving member loses their access for good: re-adding them restores nothing. Refused while they are the only
     * one named on an item, because deleting the last row would publish it.
     *
     * Call inside the transaction that holds the Incident lock.
     */
    public function dropFor(Incident $incident, Principal $leaving, Principal $author): void
    {
        $rows = NamedMember::query()->where('incident_id', $incident->id)->where('principal_id', $leaving->id)->get();
        if ($rows->isEmpty()) {
            return;
        }
        $stranded = [];
        foreach ($rows as $row) {
            $others = NamedMember::query()->where('evidence_id', $row->evidence_id)->whereKeyNot($row->id)->exists();
            if (! $others) {
                $code = Evidence::query()->whereKey($row->evidence_id)->value('code');
                assert(is_string($code));
                $stranded[] = $code;
            }
        }
        if ($stranded !== []) {
            sort($stranded);
            throw new ConflictHttpException("{$leaving->username} is the only member named on ".implode(', ', $stranded).'. Restrict it to someone else first.');
        }
        foreach ($rows as $row) {
            $row->tombstone($row->version, $author);
        }
    }

    private function name(Incident $incident, Evidence $evidence, Principal $principal, Principal $author): void
    {
        NamedMember::query()->create([
            'incident_id' => $incident->id,
            'evidence_id' => $evidence->id,
            'principal_id' => $principal->id,
            'author_id' => $author->id,
        ]);
    }

    private function lock(Incident $incident): void
    {
        Incident::query()->whereKey($incident->id)->lockForUpdate()->first();
    }

    /**
     * @param  list<string>  $usernames
     * @return list<Principal>
     */
    private function members(Incident $incident, array $usernames): array
    {
        $found = [];
        foreach ($usernames as $username) {
            $principal = Principal::query()->where('username', $username)->where('kind', PrincipalKind::Human)->first();
            $member = $principal !== null && IncidentMember::query()->where('incident_id', $incident->id)->where('principal_id', $principal->id)->exists();
            if ($principal === null || ! $member) {
                throw ValidationException::withMessages(['named_members' => "{$username} is not a member of this Incident."]);
            }
            $found[] = $principal;
        }

        return $found;
    }
}
