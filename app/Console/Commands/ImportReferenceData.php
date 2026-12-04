<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Principal;
use App\ReferenceData\ImportReferenceBundle;
use App\ReferenceData\ImportStatus;
use App\ReferenceData\InvalidBundle;
use App\ReferenceData\ReferenceAccess;
use App\ReferenceData\ReferenceImport;
use App\ReferenceData\Sources\ReferenceSource;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class ImportReferenceData extends Command
{
    protected $signature = 'reference-data:import
        {source : attack (MITRE ATT&CK Enterprise), kev (CISA Known Exploited Vulnerabilities) or stix (any STIX 2.1 bundle file)}
        {--as= : Username of the Lead or Admin recorded as Author}
        {--file= : Read this file instead of downloading the source (required for stix)}';

    protected $description = 'Download and load Reference Data now, as the web import does but without the queue';

    public function handle(): int
    {
        $source = ReferenceSource::tryFrom((string) $this->argument('source'));
        if ($source === null) {
            return $this->refuse('Unknown source; use attack, kev or stix');
        }
        $author = Principal::query()->where('username', (string) $this->option('as'))->first();
        if ($author === null || ! ReferenceAccess::of($author)->canEdit) {
            return $this->refuse('--as must name a Lead or an Admin (Reference Data is changed in their name)');
        }

        $fetched = $this->fetch($source);
        if (is_int($fetched)) {
            return $fetched;
        }
        [$raw, $origin] = $fetched;
        try {
            $stix = $source->toStix($raw);
        } catch (InvalidBundle $invalid) {
            return $this->refuse($invalid->getMessage());
        }
        unset($raw);

        $id = (string) Str::uuid7();
        $path = "reference-imports/{$id}.json";
        Storage::put($path, $stix);
        unset($stix);
        ReferenceImport::queue($id, "{$source->label()} ({$origin})", $path, $author);
        ImportReferenceBundle::dispatchSync($id);

        $import = ReferenceImport::query()->findOrFail($id);
        if ($import->status !== ImportStatus::Succeeded) {
            return $this->refuse("Import failed: {$import->error}");
        }
        $loaded = collect($import->counts ?? [])->filter()->map(static fn (int $n, string $kind): string => "{$n} {$kind}")->join(', ');
        $this->info(($loaded === '' ? 'Nothing new or changed' : "Loaded or updated {$loaded}")."; {$import->skipped} skipped.");

        return self::SUCCESS;
    }

    /** @return array{string, string}|int the contents and where they came from, or the exit code */
    private function fetch(ReferenceSource $source): array|int
    {
        $file = $this->option('file');
        if (is_string($file) && $file !== '') {
            $raw = is_readable($file) ? file_get_contents($file) : false;

            return $raw === false ? $this->refuse("Cannot read {$file}") : [$raw, basename($file)];
        }
        $url = $source->url();
        if ($url === null) {
            return $this->refuse("The {$source->value} source needs --file");
        }
        $this->line("Downloading {$url}");
        try {
            $response = Http::timeout(300)->get($url);
        } catch (ConnectionException $e) {
            return $this->refuse("Download of {$url} failed: {$e->getMessage()}");
        }
        if ($response->failed()) {
            return $this->refuse("Download of {$url} failed: HTTP {$response->status()}");
        }

        return [$response->body(), $url];
    }

    private function refuse(string $message): int
    {
        $this->error($message);

        return self::FAILURE;
    }
}
