<?php

declare(strict_types=1);

namespace App\Agents;

/** The Agent Run the request in flight names. Bound `scoped` so Octane starts every request without one. */
final class CurrentRun
{
    public ?AgentRun $run = null;
}
