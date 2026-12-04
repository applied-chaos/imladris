<?php

declare(strict_types=1);

namespace App\Retention;

use App\Data\CountData;
use App\Data\PurgePreviewData;
use App\Evidence\StoreEvidence;
use App\Incidents\Incident;
use App\Incidents\IncidentStatus;
use App\Models\Principal;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Purge is the only hard delete (ADR 0002, 0010): the tombstone and the deletes share one transaction, then the stored
 * objects go. Every step converges when repeated, so a crash is finished by running it again.
 */
final class Purges
{
    private const array CASE_DATA = [
        'observations' => 'Observations',
        'relationships' => 'Relationships',
        'events' => 'Events',
        'findings' => 'Findings',
        'verdicts' => 'Verdicts',
        'reference_links' => 'Reference Data links',
        'imports' => 'Imports',
    ];

    public function __construct(private readonly IncidentTables $tables, private readonly RetentionPeriods $periods) {}

    /** The Retention Period of a closed, expired Incident. @throws ConflictHttpException */
    public function eligibility(Incident $incident): RetentionPeriod
    {
        $period = $this->periods->live($incident);
        if ($incident->status !== IncidentStatus::Closed || $period === null) {
            throw new ConflictHttpException("{$incident->code} is not closed with a Retention Period.");
        }
        if ($period->expires_at->isFuture()) {
            throw new ConflictHttpException("The Retention Period of {$incident->code} has not expired.");
        }

        return $period;
    }

    public function preview(Incident $incident, RetentionPeriod $period): PurgePreviewData
    {
        $manifest = $this->manifest($incident);
        $counts = [];
        foreach (self::CASE_DATA as $table => $label) {
            $query = DB::table($table)->where('incident_id', $incident->id);
            $counts[] = new CountData($label, Schema::hasColumn($table, 'deleted_at') ? $query->whereNull('deleted_at')->count() : $query->count());
        }

        return new PurgePreviewData(
            $incident->code,
            $incident->title,
            $period->closed_at->toIso8601ZuluString(),
            $period->expires_at->toIso8601ZuluString(),
            $period->expires_at->isPast(),
            count($manifest),
            array_sum(array_column($manifest, 'size_bytes')),
            $counts,
            count($manifest),
            self::digest($manifest),
        );
    }

    /** Runs the whole Purge, or just the part still to do for an Incident already tombstoned. */
    public function run(string $code, Principal $admin): IncidentTombstone
    {
        $tombstone = IncidentTombstone::query()->where('code', $code)->first()
            ?? DB::transaction(fn (): IncidentTombstone => $this->purge($code, $admin));
        $this->sweep($tombstone);

        return $tombstone->refresh();
    }

    public function sweep(IncidentTombstone $tombstone): void
    {
        if ($tombstone->blobs_removed_at !== null) {
            return;
        }
        $disk = Storage::disk(StoreEvidence::disk());
        foreach ($tombstone->storage_keys as $key) {
            if ($disk->delete($key) === false && $disk->exists($key)) {
                throw new RuntimeException("Could not delete the stored object {$key}.");
            }
        }
        IncidentTombstone::query()->whereKey($tombstone->id)->whereNull('blobs_removed_at')->update(['blobs_removed_at' => Date::now()]);
    }

    private function purge(string $code, Principal $admin): IncidentTombstone
    {
        $incident = Incident::query()->where('code', $code)->lockForUpdate()->first();
        if ($incident === null) {
            // Another run won the lock and committed first.
            return IncidentTombstone::query()->where('code', $code)->firstOrFail();
        }
        $period = $this->eligibility($incident);
        $manifest = $this->manifest($incident);

        $tombstone = IncidentTombstone::query()->create([
            'incident_id' => $incident->id,
            'code' => $incident->code,
            'title' => $incident->title,
            'opened_at' => $incident->created_at,
            'closed_at' => $period->closed_at,
            'retention_years' => $period->years,
            'retention_set_by' => $period->author_id,
            'expires_at' => $period->expires_at,
            'purged_at' => Date::now(),
            'purged_by' => $admin->id,
            'manifest' => array_map(static fn (array $m): array => array_diff_key($m, ['storage_key' => 0]), $manifest),
            'manifest_sha256' => self::digest($manifest),
            'storage_keys' => array_column($manifest, 'storage_key'),
        ]);
        DB::table('audit_log')->insert([
            'occurred_at' => Date::now(),
            'author_id' => $admin->id,
            'incident_id' => null,
            'entity_type' => 'incident_tombstones',
            'entity_id' => $tombstone->id,
            'action' => 'created',
            'before' => null,
            'after' => json_encode($tombstone->getAttributes(), JSON_THROW_ON_ERROR),
        ]);

        $this->revokeAgentTokens($incident);
        DB::select("select set_config('imladris.purging', ?, true)", [$incident->id]);
        try {
            foreach ($this->tables->ordered() as $table) {
                $table->delete($incident->id);
            }
        } finally {
            DB::select("select set_config('imladris.purging', '', true)");
        }

        return $tombstone;
    }

    private function revokeAgentTokens(Incident $incident): void
    {
        $tokens = DB::table('agent_tokens')->where('incident_id', $incident->id)->pluck('passport_token_id')->all();
        DB::table('oauth_access_tokens')->whereIn('id', $tokens)->update(['revoked' => true]);
    }

    /** @return list<array{code: string, sha256: string, size_bytes: int, status: string, storage_key: string}> */
    private function manifest(Incident $incident): array
    {
        $rows = DB::table('evidence')->where('incident_id', $incident->id)->orderBy('code')->get(['code', 'sha256', 'size_bytes', 'status', 'storage_key']);

        return array_values($rows->map(static fn (object $r): array => [
            'code' => (string) $r->code,
            'sha256' => (string) $r->sha256,
            'size_bytes' => (int) $r->size_bytes,
            'status' => (string) $r->status,
            'storage_key' => (string) $r->storage_key,
        ])->all());
    }

    /** @param  list<array{code: string, sha256: string, size_bytes: int, status: string, storage_key: string}>  $manifest */
    private static function digest(array $manifest): string
    {
        $lines = '';
        foreach ($manifest as $m) {
            $lines .= "{$m['code']} {$m['sha256']} {$m['size_bytes']}\n";
        }

        return hash('sha256', $lines);
    }
}
