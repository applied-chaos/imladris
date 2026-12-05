<?php

declare(strict_types=1);

namespace App\Nvd;

use App\Models\Principal;
use App\ReferenceData\ImportStatus;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/** One Mirror run: fetch each feed whose `.meta` hash changed, load it, then refresh the Reference items that name its CVEs. */
final class NvdMirrorRunner
{
    public function __construct(private readonly NvdMirror $mirror, private readonly NvdRefresh $refresh) {}

    /**
     * Never throws for a failed feed: the run ends `failed` with the reason, and feeds already loaded stay loaded.
     *
     * @param  'all'|'modified'|'yearly'  $only
     */
    public function execute(NvdMirrorRun $run, string $only = 'all', ?string $directory = null, bool $force = false): NvdMirrorRun
    {
        $run->update(['status' => ImportStatus::Running, 'started_at' => $run->started_at ?? Date::now()]);
        $progress = [];
        try {
            foreach (NvdFeeds::names($only) as $name) {
                $progress[$name] = ['state' => 'loading', 'cves' => 0];
                $progress[$name] = $this->feed($run, $name, $directory, $force, $progress);
                $run->update(['progress' => $progress]);
            }
            $updated = $this->refresh->run($run, $this->author($run));
            $run->update([
                'status' => ImportStatus::Succeeded, 'finished_at' => Date::now(), 'items_updated' => $updated['updated'],
                'message' => $updated['message'],
            ]);
        } catch (Throwable $e) {
            $run->update(['status' => ImportStatus::Failed, 'finished_at' => Date::now(), 'progress' => $progress, 'message' => mb_substr($e->getMessage(), 0, 1000)]);
        }

        return $run->refresh();
    }

    /**
     * @param  array<string, array{state: string, cves: int}>  $progress
     * @return array{state: string, cves: int}
     */
    private function feed(NvdMirrorRun $run, string $name, ?string $directory, bool $force, array $progress): array
    {
        $metaText = $directory === null ? $this->remote("{$name}.meta")->body() : $this->local($directory, "{$name}.meta");
        $meta = NvdFeeds::parseMeta($metaText) ?? throw new RuntimeException("{$name}.meta has no SHA-256");
        $held = NvdFeed::query()->find($name);
        if (! $force && $held !== null && $held->sha256 === $meta['sha256']) {
            return ['state' => 'unchanged', 'cves' => $held->cve_count];
        }

        $tick = static function (int $count) use ($run, $name, $progress): void {
            $run->update(['progress' => [...$progress, $name => ['state' => 'loading', 'cves' => $count]]]);
        };
        if ($directory !== null) {
            $stream = fopen($this->path($directory, "{$name}.json.gz"), 'rb');
        } else {
            $stream = $this->download($name);
        }
        if ($stream === false) {
            throw new RuntimeException("Cannot read {$name}.json.gz");
        }
        try {
            $count = $this->mirror->load($stream, $name, $meta['sha256'], $meta['modified'], $tick);
        } finally {
            fclose($stream);
        }

        return ['state' => 'loaded', 'cves' => $count];
    }

    /** @return resource the stored feed, replaced on the default disk */
    private function download(string $name): mixed
    {
        $tmp = tempnam(sys_get_temp_dir(), 'nvd');
        if ($tmp === false) {
            throw new RuntimeException('No temporary file for the NVD download');
        }
        try {
            $response = $this->remote("{$name}.json.gz", ['sink' => $tmp]);
            if ($response->failed()) {
                throw new RuntimeException("Download of {$name}.json.gz failed: HTTP {$response->status()}");
            }
            $in = fopen($tmp, 'rb');
            if ($in === false) {
                throw new RuntimeException("Cannot read the download of {$name}");
            }
            Storage::writeStream("nvd/feeds/{$name}.json.gz", $in);
            fclose($in);
        } finally {
            @unlink($tmp);
        }
        $stored = Storage::readStream("nvd/feeds/{$name}.json.gz");
        if (! is_resource($stored)) {
            throw new RuntimeException("The stored {$name}.json.gz cannot be read");
        }

        return $stored;
    }

    /** @param array<string, mixed> $options */
    private function remote(string $file, array $options = []): Response
    {
        $base = config('nvd.feed_url');
        $url = (is_string($base) ? rtrim($base, '/') : '')."/{$file}";
        try {
            $response = Http::timeout(600)->withOptions($options)->get($url);
        } catch (ConnectionException $e) {
            throw new RuntimeException("Download of {$url} failed: {$e->getMessage()}", 0, $e);
        }
        if ($response->failed()) {
            throw new RuntimeException("Download of {$url} failed: HTTP {$response->status()}");
        }

        return $response;
    }

    private function path(string $directory, string $file): string
    {
        return rtrim($directory, '/')."/{$file}";
    }

    private function local(string $directory, string $file): string
    {
        $path = $this->path($directory, $file);
        $text = is_readable($path) ? file_get_contents($path) : false;

        return $text === false ? throw new RuntimeException("Cannot read {$path}") : $text;
    }

    private function author(NvdMirrorRun $run): ?Principal
    {
        return NvdAuthor::resolve($run->requested_by);
    }
}
