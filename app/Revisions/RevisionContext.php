<?php

declare(strict_types=1);

namespace App\Revisions;

use App\Agents\CurrentRun;
use App\Models\Principal;
use Illuminate\Http\Request;

/** Who is writing a Revision and why: the Principal, the Agent Run they named (if any) and the stated reason. */
final readonly class RevisionContext
{
    public function __construct(public Principal $author, public ?string $agentRunId, public ?string $reason) {}

    /** For a request that already passed `run.open`: an Agent's Run is the one the request named. */
    public static function forRequest(Request $request, ?string $reason): self
    {
        $author = $request->user();
        assert($author instanceof Principal);

        return new self($author, app(CurrentRun::class)->run?->id, $reason);
    }
}
