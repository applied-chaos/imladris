<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Agents\AgentRun;
use App\Agents\RunClosure;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('agent-runs:close-idle')]
#[Description('Close Agent Runs that no request has named for 24 hours')]
final class CloseIdleAgentRuns extends Command
{
    public function handle(): int
    {
        $closed = 0;
        AgentRun::query()->idle()->each(static function (AgentRun $run) use (&$closed): void {
            $run->close(RunClosure::Idle);
            $closed++;
        });
        $this->info("Closed {$closed} idle Agent Run(s).");

        return self::SUCCESS;
    }
}
