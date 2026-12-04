<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Agents\AgentTokens;
use App\Findings\Findings;
use App\Incidents\Incident;
use App\Incidents\IncidentStatus;
use App\Incidents\OpenIncident;
use App\Incidents\Role;
use App\Incidents\StatusChanges;
use App\Models\Principal;
use App\Models\PrincipalKind;
use App\Observations\Kind;
use App\Observations\Observations;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Sample people and Incidents for opening pages in a browser during development. Safe to run again. */
final class DevSeed extends Command
{
    protected $signature = 'dev:seed';

    protected $description = 'Seed sample people, Incidents, members, an Agent token and a few records (local environment only)';

    public function handle(OpenIncident $open, Observations $observations, Findings $findings, AgentTokens $tokens, StatusChanges $status): int
    {
        if (! app()->environment('local')) {
            $this->error('dev:seed only runs when APP_ENV is local.');

            return self::FAILURE;
        }

        $people = [];
        foreach (['j.okafor', 'm.arden', 's.patel', 'r.chen', 'k.mensah'] as $name) {
            $people[$name] = Principal::query()->updateOrCreate(
                ['issuer' => 'dev', 'subject' => $name],
                ['kind' => PrincipalKind::Human, 'username' => $name, 'display_name' => $name, 'is_admin' => $name === 'k.mensah'],
            );
        }

        if (Incident::query()->where('title', 'Finance file-server intrusion')->doesntExist()) {
            DB::transaction(function () use ($open, $observations, $findings, $tokens, $status, $people): void {
                $finance = $open($people['j.okafor'], 'Finance file-server intrusion', 'An external actor reached the finance file server through a VPN account after a password spray.', null, null, [
                    ['username' => 'm.arden', 'role' => Role::Analyst],
                    ['username' => 's.patel', 'role' => Role::Analyst],
                    ['username' => 'r.chen', 'role' => Role::Viewer],
                ]);
                $status->change($finance, $finance->version, IncidentStatus::Contained, 'Spread stopped', $people['j.okafor']);
                $observations->record($finance, Kind::Host, ['name' => 'fs-fin-01', 'os' => 'Windows Server 2022'], $people['m.arden']);
                $observations->record($finance, Kind::Host, ['name' => 'dc-02'], $people['m.arden']);
                $observations->record($finance, Kind::IpAddress, ['address' => '203.0.113.50'], $people['s.patel']);
                $findings->record($finance, 'The actor used svc_backup after a password spray', '', 70, [], $people['m.arden']);
                $tokens->issue($finance, $people['s.patel'], 'agent:enrich', CarbonImmutable::now()->addDays(60));
                $tokens->issue($finance, $people['m.arden'], 'agent:triage-bot', CarbonImmutable::now()->addDays(2));
            });
        }

        if (Incident::query()->where('title', 'Suspicious OAuth consent grants')->doesntExist()) {
            DB::transaction(static fn () => $open($people['s.patel'], 'Suspicious OAuth consent grants', '', null, null, [['username' => 'j.okafor', 'role' => Role::Viewer]]));
        }

        $this->info('Seeded. Sign in with /dev/login/j.okafor (Lead), m.arden, s.patel, r.chen or k.mensah (?admin=1).');

        return self::SUCCESS;
    }
}
