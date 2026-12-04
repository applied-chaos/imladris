<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Incidents;

use App\Agents\AgentToken;
use App\Data\AgentTokenData;
use App\Data\MemberData;
use App\Data\MemberRowData;
use App\Data\MembersPageData;
use App\Evidence\Evidence;
use App\Evidence\NamedMember;
use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Incidents\IncidentMember;
use App\Incidents\Role;
use App\Models\PrincipalKind;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class MembersController extends Controller
{
    #[RequiresRole(Role::Viewer)]
    public function __invoke(Request $request, string $code): Response
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $id = $access->incident->id;
        $lead = $access->role === Role::Lead;
        $person = $principal->kind === PrincipalKind::Human;
        $canTokens = $person && $access->role->atLeast(Role::Analyst);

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

        return Inertia::render('Incidents/Members', ['members' => new MembersPageData(array_values($members), array_values($tokens), $lead && $person, $canTokens)]);
    }
}
