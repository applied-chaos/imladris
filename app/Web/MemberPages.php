<?php

declare(strict_types=1);

namespace App\Web;

use App\Agents\AgentToken;
use App\Data\AgentTokenData;
use App\Data\MemberData;
use App\Data\MemberRowData;
use App\Data\MembersPageData;
use App\Evidence\Evidence;
use App\Evidence\NamedMember;
use App\Incidents\IncidentAccess;
use App\Incidents\IncidentMember;
use App\Incidents\Role;
use App\Models\Principal;

/** The Members page: who is in the Incident, which Evidence each is named on (Leads only), and Agent tokens. */
final class MemberPages
{
    public function for(IncidentAccess $access, Principal $principal): MembersPageData
    {
        $id = $access->incident->id;
        $caps = Capabilities::of($access, $principal);
        $lead = $access->role === Role::Lead;
        $canTokens = $caps->analystPerson();

        $named = [];
        if ($lead) {
            $codes = Evidence::query()->where('incident_id', $id)->pluck('code', 'id');
            foreach (NamedMember::query()->where('incident_id', $id)->get() as $row) {
                $evidenceCode = $codes->get($row->evidence_id);
                if (is_string($evidenceCode)) {
                    $named[$row->principal_id][] = $evidenceCode;
                }
            }
        }
        $members = IncidentMember::query()->where('incident_id', $id)->with(['principal', 'adder'])->orderBy('created_at')->orderBy('id')->get()
            ->map(static fn (IncidentMember $m): MemberRowData => new MemberRowData(MemberData::fromMember($m), $named[$m->principal_id] ?? []))->all();
        $tokens = $canTokens
            ? AgentToken::query()->where('incident_id', $id)->with(['agent', 'issuer'])->orderByDesc('created_at')->orderByDesc('id')->get()
                ->map(static fn (AgentToken $t): AgentTokenData => AgentTokenData::fromToken($t))->all()
            : [];

        return new MembersPageData(array_values($members), array_values($tokens), $caps->manage(), $canTokens, $caps->writeAsPerson());
    }
}
