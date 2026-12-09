<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Agents\AgentRun;
use App\Models\Principal;
use Illuminate\Support\Facades\Date;

/** Agents, their tokens and Runs for tests. */
final class Agents
{
    public static function create(string $username = 'triage-bot'): Principal
    {
        return Principal::factory()->agent()->create(['username' => $username, 'display_name' => $username]);
    }

    /** The Agent calling the API with a token of one scope; add `->inRun()` and `->idempotent()` for writes. */
    public static function api(Principal $agent, string $scope = 'agent:write'): Api
    {
        return Api::as($agent, [$scope]);
    }

    public static function openRun(Principal $agent, ?string $lastActivity = null): AgentRun
    {
        $at = Date::now();

        return AgentRun::query()->create([
            'agent_id' => $agent->id,
            'model' => 'claude-test',
            'tools' => ['imladris'],
            'purpose' => 'Triage',
            'opened_at' => $at,
            'last_activity_at' => $lastActivity !== null ? Date::parse($lastActivity) : $at,
        ]);
    }
}
