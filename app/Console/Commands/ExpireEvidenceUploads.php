<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Evidence\ExpireUploads;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('evidence:expire-uploads')]
#[Description('Fail abandoned Evidence uploads and abort multipart uploads that no Evidence Item names')]
final class ExpireEvidenceUploads extends Command
{
    public function handle(ExpireUploads $expiry): int
    {
        $result = $expiry->run();
        $this->info("Expired {$result['expired']} abandoned upload(s); aborted {$result['aborted']} orphaned multipart upload(s).");

        return self::SUCCESS;
    }
}
