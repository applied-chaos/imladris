<?php

declare(strict_types=1);

namespace App\Observations;

use App\Data\HistoryChangeData;
use App\Data\HistoryEntryData;
use App\Data\ObservationHistoryData;
use App\Evidence\EvidenceAccess;
use App\Models\Principal;
use App\Records\AuditRows;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/** The audit log rows for one Observation and for the Relationships, Citations and Merges that touch it. */
final class History
{
    private const NOUNS = [
        'observations' => 'Observation',
        'relationships' => 'Relationship',
        'citations' => 'Citation',
        'observation_merges' => 'Merge',
        'verdicts' => 'Verdict',
        'events' => 'Event',
        'event_links' => 'Link',
        'reference_links' => 'Reference Link',
    ];

    private const VERBS = ['created' => 'created', 'updated' => 'edited', 'deleted' => 'deleted'];

    /** Columns holding the id of another record, shown as its code. */
    private const REFERENCES = ['host_id', 'linked_id', 'source_id', 'target_id', 'evidence_id', 'reference_id'];

    /** Columns that say where a record is, not what it says. */
    private const PLUMBING = [
        'id', 'incident_id', 'version', 'created_at', 'updated_at', 'deleted_at', 'author_id', 'natural_key', 'name',
        'claim_id', 'claim_type', 'observation_id', 'source_type', 'duplicate_of_id', 'survivor_id', 'absorbed_id', 'reversed_by',
        'moved', 'merged_into_id', 'reference_revision', 'event_id', 'link_revision',
    ];

    public function for(Observation $observation, Principal $viewer, int $limit, ?int $cursor): ObservationHistoryData
    {
        return $this->page($this->touching($observation), $viewer, $limit, $cursor);
    }

    public function page(Builder $scope, Principal $viewer, int $limit, ?int $cursor): ObservationHistoryData
    {
        $total = (clone $scope)->count();
        $rows = (clone $scope)->when($cursor !== null, static fn ($q) => $q->where('audit_log.sequence', '<', $cursor))
            ->join('principals', 'principals.id', '=', 'audit_log.author_id')
            ->orderByDesc('audit_log.sequence')->limit($limit + 1)
            ->get(['audit_log.*', 'principals.username as author_name'])->all();
        $shown = array_slice($rows, 0, $limit);
        $names = $this->names($shown);
        $hidden = $this->hiddenEvidence($shown, $viewer);

        return new ObservationHistoryData(
            $total,
            array_map(fn (stdClass $row): HistoryEntryData => $this->entry($row, $names, $hidden), $shown),
            count($rows) > $limit && $shown !== [] ? AuditRows::int(end($shown)->sequence) : null,
        );
    }

    private function touching(Observation $observation): Builder
    {
        $me = $observation->id;
        $edges = [];
        foreach (DB::table('audit_log')->where('incident_id', $observation->incident_id)->where('entity_type', 'relationships')
            ->where(static fn (Builder $q) => $q->whereRaw("after->>'source_id' = ?", [$me])->orWhereRaw("after->>'target_id' = ?", [$me])
                ->orWhereRaw("before->>'source_id' = ?", [$me])->orWhereRaw("before->>'target_id' = ?", [$me]))
            ->distinct()->pluck('entity_id') as $id) {
            $edges[] = is_string($id) ? $id : '';
        }
        $verdicts = $this->claimsOf('verdicts', 'observation_id', $observation);
        $links = $this->claimsOf('reference_links', 'source_id', $observation);
        $claims = '{'.implode(',', [$me, ...$edges, ...$verdicts, ...$links]).'}';

        return DB::table('audit_log')->where('audit_log.incident_id', $observation->incident_id)->where(static function (Builder $q) use ($me, $edges, $verdicts, $links, $claims): void {
            $q->where(static fn (Builder $w) => $w->where('audit_log.entity_type', 'observations')->where('audit_log.entity_id', $me))
                ->orWhere(static fn (Builder $w) => $w->where('audit_log.entity_type', 'relationships')->whereIn('audit_log.entity_id', $edges))
                ->orWhere(static fn (Builder $w) => $w->where('audit_log.entity_type', 'verdicts')->whereIn('audit_log.entity_id', $verdicts))
                ->orWhere(static fn (Builder $w) => $w->where('audit_log.entity_type', 'reference_links')->whereIn('audit_log.entity_id', $links))
                ->orWhere(static fn (Builder $w) => $w->where('audit_log.entity_type', 'citations')
                    ->where(static fn (Builder $c) => $c->whereRaw("audit_log.after->>'claim_id' = any(?)", [$claims])
                        ->orWhereRaw("audit_log.before->>'claim_id' = any(?)", [$claims])))
                ->orWhere(static fn (Builder $w) => $w->where('audit_log.entity_type', 'observation_merges')
                    ->where(static fn (Builder $m) => $m->whereRaw("audit_log.after->>'survivor_id' = ?", [$me])->orWhereRaw("audit_log.after->>'absorbed_id' = ?", [$me])));
        });
    }

    /**
     * Ids of the records of a table that were ever attached to the Observation, including withdrawn ones and ones a Merge moved away.
     *
     * @return list<string>
     */
    private function claimsOf(string $table, string $column, Observation $observation): array
    {
        $ids = [];
        foreach (DB::table('audit_log')->where('incident_id', $observation->incident_id)->where('entity_type', $table)
            ->where(static fn (Builder $q) => $q->whereRaw('after->>? = ?', [$column, $observation->id])->orWhereRaw('before->>? = ?', [$column, $observation->id]))
            ->distinct()->pluck('entity_id') as $id) {
            $ids[] = is_string($id) ? $id : '';
        }

        return $ids;
    }

    /**
     * @param  list<stdClass>  $rows
     * @return array<string, string> record id to its code
     */
    private function names(array $rows): array
    {
        $ids = [];
        foreach ($rows as $row) {
            foreach ([AuditRows::snapshot($row->before), AuditRows::snapshot($row->after)] as $snapshot) {
                foreach ($row->entity_type === 'event_links' ? [...self::REFERENCES, 'observation_id'] : self::REFERENCES as $column) {
                    $value = $snapshot[$column] ?? null;
                    if (is_string($value)) {
                        $ids[] = $value;
                    }
                }
            }
        }
        $ids = array_values(array_unique($ids));

        $names = [];
        foreach (['observations', 'evidence', 'reference_items'] as $table) {
            foreach (DB::table($table)->whereIn('id', $ids)->pluck('code', 'id') as $id => $code) {
                $names[(string) $id] = is_string($code) ? $code : '';
            }
        }

        return $names;
    }

    /**
     * Restricted Evidence the viewer is not named on: Citations of it keep their Evidence code but lose locator and excerpt.
     *
     * @param  list<stdClass>  $rows
     * @return list<string>
     */
    private function hiddenEvidence(array $rows, Principal $viewer): array
    {
        $ids = [];
        foreach ($rows as $row) {
            if ($row->entity_type === 'citations') {
                foreach ([AuditRows::snapshot($row->before), AuditRows::snapshot($row->after)] as $snapshot) {
                    $ids[] = AuditRows::str($snapshot['evidence_id'] ?? null);
                }
            }
        }

        return EvidenceAccess::hiddenFrom($viewer, array_values(array_unique(array_filter($ids))));
    }

    /**
     * @param  array<string, string>  $names
     * @param  list<string>  $hidden
     */
    private function entry(stdClass $row, array $names, array $hidden): HistoryEntryData
    {
        $before = AuditRows::snapshot($row->before);
        $after = AuditRows::snapshot($row->after);
        $type = is_string($row->entity_type) ? $row->entity_type : '';
        if ($type === 'citations' && in_array(AuditRows::str($after['evidence_id'] ?? $before['evidence_id'] ?? null), $hidden, true)) {
            $before = array_diff_key($before, ['locator' => 0, 'excerpt' => 0]);
            $after = array_diff_key($after, ['locator' => 0, 'excerpt' => 0]);
        }
        if ($type === 'event_links') {
            $before = self::linked($before);
            $after = self::linked($after);
        }
        $code = $after['code'] ?? $before['code'] ?? ($type === 'citations' ? ($names[AuditRows::str($after['evidence_id'] ?? $before['evidence_id'] ?? null)] ?? null) : null);

        return new HistoryEntryData(
            AuditRows::int($row->sequence),
            AuditRows::str($row->occurred_at),
            AuditRows::str($row->author_name),
            (self::NOUNS[$type] ?? $type).(is_string($code) ? " {$code}" : ''),
            $this->action(AuditRows::str($row->action), $type, $before, $after),
            $this->changes($before, $after, $names),
        );
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    private static function linked(array $snapshot): array
    {
        return isset($snapshot['observation_id']) ? ['linked_id' => $snapshot['observation_id']] + $snapshot : $snapshot;
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    private function action(string $action, string $type, array $before, array $after): string
    {
        if ($action !== 'updated') {
            return self::VERBS[$action] ?? $action;
        }
        if ($type === 'observations' && ($before['merged_into_id'] ?? null) !== ($after['merged_into_id'] ?? null)) {
            return ($after['merged_into_id'] ?? null) !== null ? 'merged' : 'unmerged';
        }
        if ($type === 'observation_merges' && ($after['reversed_at'] ?? null) !== null) {
            return 'reversed';
        }
        foreach (['source_id', 'target_id', 'claim_id'] as $column) {
            if (($before[$column] ?? null) !== ($after[$column] ?? null)) {
                return 'moved';
            }
        }

        return self::VERBS['updated'];
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @param  array<string, string>  $names
     * @return list<HistoryChangeData>
     */
    private function changes(array $before, array $after, array $names): array
    {
        $was = self::flat($before, $names);
        $now = self::flat($after, $names);
        $changes = [];
        foreach (array_keys($now + $was) as $field) {
            if (($was[$field] ?? '') !== ($now[$field] ?? '')) {
                $changes[] = new HistoryChangeData((string) $field, $was[$field] ?? '', $now[$field] ?? '');
            }
        }

        return $changes;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @param  array<string, string>  $names
     * @return array<string, string>
     */
    private static function flat(array $snapshot, array $names): array
    {
        $out = [];
        foreach ($snapshot as $key => $value) {
            if ($key === 'details' && is_array($value)) {
                foreach ($value as $field => $detail) {
                    $out[(string) $field] = self::show($detail);
                }
            } elseif ($key === 'references' && is_array($value)) {
                foreach ($value as $field => $codes) {
                    $out[(string) $field] = self::show($codes);
                }
            } elseif (in_array($key, self::REFERENCES, true)) {
                $out[substr($key, 0, -3)] = is_string($value) ? ($names[$value] ?? $value) : '';
            } elseif (! in_array($key, self::PLUMBING, true)) {
                $out[$key] = self::show($value);
            }
        }

        return $out;
    }

    private static function show(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_array($value) => implode(', ', array_map(self::show(...), $value)),
            is_scalar($value) => (string) $value,
            default => '',
        };
    }
}
