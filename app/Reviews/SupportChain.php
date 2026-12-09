<?php

declare(strict_types=1);

namespace App\Reviews;

use Illuminate\Support\Facades\DB;

/**
 * What lies behind one Assertion Revision: every Observation and every other Assertion Revision it reaches by following
 * `assertion_links` (ADR 0041), through the exact Revisions the links name. A thing counts as `supporting` when every link on
 * the path to it is a `supports` link; a contradicting link anywhere on the path makes it context, not support.
 *
 * Retractions, Clock-skew Corrections and refutations are found by looking these up, never by a stored flag.
 */
final readonly class SupportChain
{
    /**
     * @param  array<string, bool>  $observations  Observation id => supporting
     * @param  array<string, string|null>  $via  Observation id => id of the Assertion it was reached through, null when the root cites it
     * @param  array<string, array{assertion_id: string, supporting: bool}>  $revisions  Revision id => its Assertion and whether it supports
     */
    private function __construct(public array $observations, public array $via, public array $revisions) {}

    /**
     * @param  list<string>  $revisionIds
     * @return array<string, self> by the root Revision id; every id given has an entry
     */
    public static function walk(array $revisionIds): array
    {
        $chains = array_fill_keys($revisionIds, new self([], [], []));
        if ($revisionIds === []) {
            return $chains;
        }

        $roots = '{'.implode(',', $revisionIds).'}';
        // The recursion carries `supporting` in its key, so it terminates even if the same Revision is reached both ways.
        $with = <<<'SQL'
            with recursive walk(root, revision_id, supporting) as (
                select r, r, true from unnest(?::uuid[]) as r
                union
                select w.root, l.target_revision_id, w.supporting and l.relation = 'supports' from walk w
                    join assertion_links l on l.assertion_revision_id = w.revision_id
                    where l.target_revision_id is not null
            )
            SQL;

        /** @var list<object{root: string, observation_id: string, supporting: bool, direct: bool, via: string|null}> $observations */
        $observations = DB::select($with.<<<'SQL'

            select w.root, l.target_observation_id as observation_id, bool_or(w.supporting and l.relation = 'supports') as supporting,
                bool_or(w.revision_id = w.root) as direct, min(r.record_id::text) filter (where w.revision_id <> w.root) as via
            from walk w
                join assertion_links l on l.assertion_revision_id = w.revision_id
                join assertion_revisions r on r.id = w.revision_id
            where l.target_observation_id is not null
            group by w.root, l.target_observation_id
            SQL, [$roots]);
        /** @var list<object{root: string, revision_id: string, assertion_id: string, supporting: bool}> $revisions */
        $revisions = DB::select($with.<<<'SQL'

            select w.root, w.revision_id, r.record_id as assertion_id, bool_or(w.supporting) as supporting
            from walk w join assertion_revisions r on r.id = w.revision_id
            where w.revision_id <> w.root
            group by w.root, w.revision_id, r.record_id
            SQL, [$roots]);

        $byObservation = [];
        $byVia = [];
        foreach ($observations as $row) {
            $byObservation[$row->root][$row->observation_id] = (bool) $row->supporting;
            $byVia[$row->root][$row->observation_id] = $row->direct ? null : $row->via;
        }
        $byRevision = [];
        foreach ($revisions as $row) {
            $byRevision[$row->root][$row->revision_id] = ['assertion_id' => $row->assertion_id, 'supporting' => (bool) $row->supporting];
        }
        foreach ($revisionIds as $root) {
            $chains[$root] = new self($byObservation[$root] ?? [], $byVia[$root] ?? [], $byRevision[$root] ?? []);
        }

        return $chains;
    }

    /** @return list<string> */
    public function supportingObservationIds(): array
    {
        return array_keys(array_filter($this->observations));
    }
}
