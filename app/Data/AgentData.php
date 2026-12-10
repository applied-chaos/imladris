<?php

declare(strict_types=1);

namespace App\Data;

use App\Agents\AgentRun;
use App\Models\Principal;
use App\Timeline\Track;
use Illuminate\Support\Facades\Date;
use Laravel\Passport\Passport;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** An Agent Principal. `default_track` is the timeline track its Observations sit on unless they or their source say otherwise. `active_tokens` counts tokens neither revoked nor expired; `open_runs` counts Runs not yet closed. */
#[TypeScript]
final class AgentData extends Data
{
    public function __construct(
        public string $id,
        public string $username,
        public string $display_name,
        public int $active_tokens,
        public int $open_runs,
        public string $created_at,
        public ?Track $default_track,
    ) {}

    public static function fromAgent(Principal $agent): self
    {
        $active = Passport::token()->newQuery()->where('user_id', $agent->id)->where('revoked', false)
            ->where(static fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', Date::now()))->count();
        $open = AgentRun::query()->where('agent_id', $agent->id)->whereNull('closed_at')->count();

        return new self($agent->id, $agent->username, $agent->effectiveName(), $active, $open, $agent->created_at->toIso8601String(), $agent->default_track);
    }
}
