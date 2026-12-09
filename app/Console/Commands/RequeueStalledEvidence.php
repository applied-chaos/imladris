<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Evidence\EvidenceItem;
use App\Evidence\EvidenceState;
use App\Evidence\VerifyEvidence;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Date;

#[Signature('evidence:requeue-stalled')]
#[Description('Queue verification again for Evidence Items stuck verifying past the stall timeout')]
final class RequeueStalledEvidence extends Command
{
    public function handle(): int
    {
        $queued = 0;
        EvidenceItem::query()
            ->where('state', EvidenceState::Verifying)
            ->where('updated_at', '<', Date::now()->subMinutes(config()->integer('evidence.stall_minutes')))
            ->each(static function (EvidenceItem $item) use (&$queued): void {
                VerifyEvidence::dispatch($item->id);
                $queued++;
            });
        $this->info("Queued {$queued} stalled Evidence Item(s).");

        return self::SUCCESS;
    }
}
