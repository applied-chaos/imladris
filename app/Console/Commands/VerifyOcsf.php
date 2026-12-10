<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Ocsf\Vendor;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('ocsf:verify')]
#[Description('Fail if the vendored OCSF schemas were edited, are missing files or have unlisted ones (offline)')]
final class VerifyOcsf extends Command
{
    public function handle(): int
    {
        $problems = Vendor::problems();
        foreach ($problems as $problem) {
            $this->error($problem);
        }
        if ($problems === []) {
            $this->info('The vendored OCSF '.Vendor::VERSION.' schemas are intact.');
        }

        return $problems === [] ? self::SUCCESS : self::FAILURE;
    }
}
