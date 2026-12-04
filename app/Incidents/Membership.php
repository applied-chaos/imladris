<?php

declare(strict_types=1);

namespace App\Incidents;

use App\Agents\AgentTokens;
use App\Evidence\Restriction;
use App\Models\Principal;
use App\Models\PrincipalKind;
use App\Records\Pap;
use App\Records\Record;
use App\Records\StaleRecord;
use App\Records\Tlp;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class Membership
{
    public function __construct(private readonly Restriction $restriction, private readonly AgentTokens $tokens) {}

    public function humanNamed(string $username): Principal
    {
        $principal = Principal::query()->where('username', $username)->where('kind', PrincipalKind::Human)->first();

        return $principal ?? throw ValidationException::withMessages(['username' => "No one called {$username} has signed in yet"]);
    }

    public function add(Incident $incident, Principal $principal, Principal $author, Role $role): IncidentMember
    {
        return DB::transaction(function () use ($incident, $principal, $author, $role): IncidentMember {
            $this->lock($incident);
            if ($this->find($incident, $principal) !== null) {
                throw new ConflictHttpException("{$principal->username} is already a member");
            }

            return IncidentMember::query()->create([
                'incident_id' => $incident->id,
                'principal_id' => $principal->id,
                'added_by' => $author->id,
                'author_id' => $author->id,
                'role' => $role,
            ]);
        });
    }

    /**
     * @param  array{role?: Role, tlp?: Tlp|null, pap?: Pap|null}  $changes
     *
     * @throws StaleRecord
     */
    public function change(Incident $incident, string $username, int $version, array $changes, Principal $author): IncidentMember
    {
        return DB::transaction(function () use ($incident, $username, $version, $changes, $author): IncidentMember {
            $this->lock($incident);
            $member = $this->named($incident, $username);
            if (isset($changes['role']) && $member->role === Role::Lead && $changes['role'] !== Role::Lead) {
                $this->ensureAnotherLead($incident, $member);
            }

            $changed = $member->change($version, $changes, $author);
            $this->tokens->revokeIfIssuerLostAccess($incident, $member->principal, $author);

            return $changed;
        });
    }

    /** @throws StaleRecord */
    public function remove(Incident $incident, string $username, int $version, Principal $author): IncidentMember
    {
        return DB::transaction(function () use ($incident, $username, $version, $author): IncidentMember {
            $this->lock($incident);
            $member = $this->named($incident, $username);
            if ($member->role === Role::Lead) {
                $this->ensureAnotherLead($incident, $member);
            }

            $this->restriction->dropFor($incident, $member->principal, $author);

            $removed = $member->tombstone($version, $author);
            $this->tokens->revokeIfIssuerLostAccess($incident, $member->principal, $author);

            return $removed;
        });
    }

    private function lock(Incident $incident): void
    {
        Incident::query()->whereKey($incident->id)->lockForUpdate()->first();
    }

    private function find(Incident $incident, Principal $principal): ?IncidentMember
    {
        return IncidentMember::query()->where('incident_id', $incident->id)->where('principal_id', $principal->id)->first();
    }

    private function named(Incident $incident, string $username): IncidentMember
    {
        $principal = Principal::query()->where('username', $username)->where('kind', PrincipalKind::Human)->first();

        return ($principal === null ? null : $this->find($incident, $principal)) ?? throw new NotFoundHttpException("{$username} is not a member");
    }

    private function ensureAnotherLead(Incident $incident, Record $leaving): void
    {
        $others = IncidentMember::query()
            ->where('incident_id', $incident->id)
            ->where('role', Role::Lead)
            ->whereKeyNot($leaving->id)
            ->exists();
        if (! $others) {
            throw new ConflictHttpException('Last Lead. Make another member Lead first.');
        }
    }
}
