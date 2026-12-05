<?php

declare(strict_types=1);

namespace App\Nvd;

use Illuminate\Support\Facades\DB;
use JsonMachine\Items;
use JsonMachine\JsonDecoder\ExtJsonDecoder;

/** Reads and writes the `nvd_mirror` table. A row only ever moves forward in `last_modified`, so feeds may be loaded in any order or twice. */
final class NvdMirror
{
    private const int CHUNK = 500;

    public function find(string $cveId): ?NvdMirrorEntry
    {
        return NvdMirrorEntry::query()->find($cveId);
    }

    /** @param list<NvdCve> $cves */
    public function store(array $cves): void
    {
        foreach (array_chunk($cves, self::CHUNK) as $chunk) {
            $unique = [];
            foreach ($chunk as $cve) {
                $unique[$cve->cveId] = $cve;
            }
            $rows = str_repeat('(?, ?, ?, ?, ?::jsonb),', count($unique));
            $bindings = [];
            foreach ($unique as $cve) {
                array_push($bindings, $cve->cveId, $cve->lastModified, $cve->vulnStatus, $cve->published, json_encode($cve->data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            }
            DB::statement(
                'insert into nvd_mirror (cve_id, last_modified, vuln_status, published, data) values '.rtrim($rows, ',')
                .' on conflict (cve_id) do update set last_modified = excluded.last_modified, vuln_status = excluded.vuln_status,'
                .' published = excluded.published, data = excluded.data where nvd_mirror.last_modified <= excluded.last_modified',
                array_map(static fn (mixed $b): mixed => $b instanceof \DateTimeInterface ? $b->format('Y-m-d H:i:s.uP') : $b, $bindings),
            );
        }
    }

    /**
     * Loads one gzip feed in one transaction, holding at most a chunk of CVEs in memory.
     *
     * @param  resource  $gzip  the open `.json.gz` stream
     * @return int the number of CVEs read
     */
    public function load($gzip, string $feed, string $sha256, ?\DateTimeInterface $feedModified, callable $tick): int
    {
        // Window 31 is zlib's gzip framing.
        stream_filter_append($gzip, 'zlib.inflate', STREAM_FILTER_READ, ['window' => 31]);

        return DB::transaction(function () use ($gzip, $feed, $sha256, $feedModified, $tick): int {
            $count = 0;
            $batch = [];
            foreach (Items::fromStream($gzip, ['pointer' => '/vulnerabilities', 'decoder' => new ExtJsonDecoder(true)]) as $entry) {
                $cve = is_array($entry) && is_array($entry['cve'] ?? null) ? NvdCve::parse($entry['cve']) : null;
                if ($cve === null) {
                    continue;
                }
                $batch[] = $cve;
                $count++;
                if (count($batch) >= self::CHUNK) {
                    $this->store($batch);
                    $batch = [];
                    $tick($count);
                }
            }
            $this->store($batch);

            NvdFeed::query()->updateOrCreate(['name' => $feed], [
                'sha256' => $sha256, 'last_modified' => $feedModified, 'cve_count' => $count, 'fetched_at' => now(),
            ]);

            return $count;
        });
    }
}
