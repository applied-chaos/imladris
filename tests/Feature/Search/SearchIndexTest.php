<?php

declare(strict_types=1);

use App\Search\SearchVector;
use Illuminate\Support\Facades\DB;

it('has a GIN index on the exact expression each full-text query uses', function (): void {
    $cases = [
        'observations_search_index' => 'select 1 from observations where '.SearchVector::OBSERVATIONS.' @@ '.SearchVector::QUERY,
        'assertion_revisions_search_index' => 'select 1 from assertion_revisions where '.SearchVector::ASSERTIONS.' @@ '.SearchVector::QUERY,
        'vulnerability_revisions_search_index' => 'select 1 from vulnerability_revisions where '.SearchVector::VULNERABILITIES.' @@ '.SearchVector::QUERY,
        'evidence_items_search_index' => 'select 1 from evidence_items where '.SearchVector::EVIDENCE.' @@ '.SearchVector::QUERY,
    ];

    DB::transaction(function () use ($cases): void {
        DB::statement('set local enable_seqscan = off');
        foreach ($cases as $index => $sql) {
            $plan = '';
            foreach (DB::select('explain '.$sql, ['zebra']) as $row) {
                $plan .= json_encode($row, JSON_THROW_ON_ERROR)."\n";
            }
            expect($plan)->toContain($index);
        }
    });
});
