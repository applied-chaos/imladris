<?php

declare(strict_types=1);

namespace App\Findings;

use App\Data\FindingHistoryEntryData;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/** The audit rows of one Finding and of the Citations that hang off it, newest first, as plain sentences. */
final class FindingHistory
{
    private const TARGET_TABLES = ['relationship' => 'relationships', 'finding' => 'findings', 'verdict' => 'verdicts', 'reference_link' => 'reference_links', 'event' => 'events'];

    /** @return list<FindingHistoryEntryData> */
    public function for(Finding $finding): array
    {
        $id = $finding->id;
        $rows = DB::table('audit_log')->join('principals', 'principals.id', '=', 'audit_log.author_id')
            ->where('audit_log.incident_id', $finding->incident_id)
            ->where(static function (Builder $q) use ($id): void {
                $q->where(static fn (Builder $w) => $w->where('audit_log.entity_type', 'findings')->where('audit_log.entity_id', $id))
                    ->orWhere(static fn (Builder $w) => $w->where('audit_log.entity_type', 'finding_citations')
                        ->where(static fn (Builder $c) => $c->whereRaw("audit_log.after->>'finding_id' = ?", [$id])->orWhereRaw("audit_log.before->>'finding_id' = ?", [$id])))
                    ->orWhere(static fn (Builder $w) => $w->where('audit_log.entity_type', 'citations')
                        ->where(static fn (Builder $c) => $c->whereRaw("audit_log.after->>'claim_id' = ?", [$id])->orWhereRaw("audit_log.before->>'claim_id' = ?", [$id])));
            })
            ->orderByDesc('audit_log.sequence')
            ->get(['audit_log.sequence', 'audit_log.occurred_at', 'audit_log.entity_type', 'audit_log.action', 'audit_log.before', 'audit_log.after', 'principals.username as author_name'])->all();
        $rows = array_values($rows);

        $codes = $this->codes($rows);

        return array_map(fn (stdClass $row): FindingHistoryEntryData => new FindingHistoryEntryData(
            self::int($row->sequence),
            self::str($row->occurred_at),
            self::str($row->author_name),
            $this->sentence($row, $codes),
        ), $rows);
    }

    /**
     * @param  array<string, string>  $codes
     */
    private function sentence(stdClass $row, array $codes): string
    {
        $before = self::snapshot($row->before);
        $after = self::snapshot($row->after);
        $action = self::str($row->action);
        $type = self::str($row->entity_type);
        if ($type === 'findings') {
            if ($action === 'created') {
                return 'Finding stated';
            }
            if ($action === 'deleted') {
                return 'Finding removed';
            }
            if (($before['review_state'] ?? null) !== ($after['review_state'] ?? null)) {
                return sprintf('Review State changed from %s to %s', self::str($before['review_state'] ?? null), self::str($after['review_state'] ?? null));
            }

            return 'Finding edited';
        }
        $snapshot = $after !== [] ? $after : $before;
        $target = $type === 'citations'
            ? ($codes[self::str($snapshot['evidence_id'] ?? null)] ?? 'Evidence')
            : ($codes[self::str($snapshot['target_id'] ?? null)] ?? 'a record');
        $stance = self::str($snapshot['stance'] ?? null);

        return match ($action) {
            'created' => sprintf('Citation of %s added%s', $target, $stance === '' ? '' : " ({$stance})"),
            'deleted' => sprintf('Citation of %s withdrawn', $target),
            default => sprintf('Citation of %s edited', $target),
        };
    }

    /**
     * @param  list<stdClass>  $rows
     * @return array<string, string> record id to code
     */
    private function codes(array $rows): array
    {
        $evidence = [];
        $targets = [];
        foreach ($rows as $row) {
            foreach ([self::snapshot($row->before), self::snapshot($row->after)] as $snapshot) {
                $evidenceId = $snapshot['evidence_id'] ?? null;
                if (is_string($evidenceId)) {
                    $evidence[] = $evidenceId;
                }
                $type = $snapshot['target_type'] ?? null;
                $targetId = $snapshot['target_id'] ?? null;
                if (is_string($type) && is_string($targetId) && isset(self::TARGET_TABLES[$type])) {
                    $targets[self::TARGET_TABLES[$type]][] = $targetId;
                }
            }
        }
        $codes = [];
        $lookups = ['evidence' => array_values(array_unique($evidence))] + array_map(static fn (array $ids): array => array_values(array_unique($ids)), $targets);
        foreach ($lookups as $table => $ids) {
            foreach (DB::table($table)->whereIn('id', $ids)->pluck('code', 'id') as $recordId => $code) {
                $codes[(string) $recordId] = is_string($code) ? $code : '';
            }
        }

        return $codes;
    }

    /** @return array<string, mixed> */
    private static function snapshot(mixed $raw): array
    {
        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        /** @var array<string, mixed> $row */
        $row = is_array($decoded) ? $decoded : [];

        return $row;
    }

    private static function str(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
