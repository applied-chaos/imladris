<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Ocsf\Vendor;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

#[Signature('ocsf:vendor {--from= : Read the export from this file instead of the schema server} {--upstream : Only compare the schema server with the vendored files}')]
#[Description('Download the pinned OCSF schema export and write the vendored JSON Schemas (the only place the schema server is called)')]
final class VendorOcsf extends Command
{
    public function handle(): int
    {
        $from = $this->option('from');
        $body = is_string($from) && $from !== '' ? file_get_contents($from) : Http::timeout(180)->throw()->get(Vendor::exportUrl())->body();
        if ($body === false) {
            $this->error('Cannot read the export.');

            return self::FAILURE;
        }

        if ($this->option('upstream')) {
            $vendored = json_decode((string) file_get_contents(Vendor::directory().'/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
            $same = is_array($vendored) && is_array($vendored['source'] ?? null) && ($vendored['source']['sha256'] ?? null) === hash('sha256', $body);
            $this->line($same ? 'The vendored schemas match the schema server.' : 'The schema server export differs from the vendored one: run `make ocsf` and review the diff.');

            return $same ? self::SUCCESS : self::FAILURE;
        }

        Vendor::write($body, Vendor::directory());
        $this->info('Vendored OCSF '.Vendor::VERSION.' ('.count(Vendor::classes()).' classes).');

        return self::SUCCESS;
    }
}
