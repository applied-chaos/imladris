<?php

declare(strict_types=1);

namespace App\Nvd;

use App\Models\Principal;
use App\Records\StaleRecord;
use App\ReferenceData\ReferenceItem;
use App\ReferenceData\RefKind;
use Illuminate\Support\Facades\DB;

/** After a Mirror run: imported Vulnerability items whose Mirror row is newer are updated, and ones NVD now Rejects are tombstoned. */
final class NvdRefresh
{
    public function __construct(private readonly NvdVulnerabilities $vulnerabilities) {}

    /** @return array{updated: int, message: string} */
    public function run(NvdMirrorRun $run, ?Principal $author): array
    {
        $stale = ReferenceItem::query()
            ->join('nvd_mirror', 'nvd_mirror.cve_id', '=', 'reference_items.external_id')
            ->where('reference_items.kind', RefKind::Vulnerability)
            ->whereRaw("jsonb_exists(reference_items.details, 'last_modified')")
            ->whereRaw("(reference_items.details->>'last_modified')::timestamptz < nvd_mirror.last_modified")
            ->select('reference_items.id')->pluck('reference_items.id');
        if ($stale->isEmpty()) {
            return ['updated' => 0, 'message' => 'No imported item needed an update.'];
        }
        if ($author === null) {
            return ['updated' => 0, 'message' => "{$stale->count()} imported items are out of date; refresh again as a Lead or Admin to update them."];
        }

        $updated = 0;
        $tombstoned = 0;
        foreach ($stale->chunk(200) as $ids) {
            foreach (ReferenceItem::query()->whereIn('id', $ids)->get() as $item) {
                $entry = $item->external_id === null ? null : NvdMirrorEntry::query()->find($item->external_id);
                if ($entry === null) {
                    continue;
                }
                try {
                    DB::transaction(function () use ($entry, $item, $author, &$updated, &$tombstoned): void {
                        if ($entry->rejected()) {
                            $item->tombstone($item->version, $author);
                            $tombstoned++;
                        } else {
                            $this->vulnerabilities->merge($item, $entry->data, $author);
                            $updated++;
                        }
                    });
                } catch (StaleRecord) {
                    // Edited since it was read; the next run picks it up again.
                }
            }
        }

        return ['updated' => $updated, 'message' => "Updated {$updated} imported items".($tombstoned > 0 ? "; withdrew {$tombstoned} now Rejected." : '.')];
    }
}
