<?php

declare(strict_types=1);

namespace App\Imports;

use App\Agents\AgentToken;
use App\Data\ImportData;
use App\Data\ImportDuplicateData;
use App\Data\ImportParserData;
use App\Data\ImportReviewCountsData;
use App\Data\ImportTypeCountData;
use App\Data\ImportWarningData;
use App\Models\PrincipalKind;
use App\Records\ReviewState;
use Illuminate\Support\Collection;

final class ImportPresenter
{
    private const string DUPLICATE = 'duplicates ';

    public function __construct(private readonly ImportLedger $ledger, private readonly RecordHandlers $handlers) {}

    /**
     * @param  list<Import>  $imports
     * @return list<ImportData>
     */
    public function imports(array $imports): array
    {
        if ($imports === []) {
            return [];
        }
        $all = $this->ledger->rows(array_map(static fn (Import $i): string => $i->id, $imports));
        $states = $this->ledger->states($all);
        $by = $all->groupBy('import_id');
        $issuers = $this->issuers($imports);

        return array_map(fn (Import $import): ImportData => $this->one($import, $by->get($import->id, new Collection), $states, $import->author_id === null ? null : ($issuers[$import->author_id] ?? null)), $imports);
    }

    /**
     * @param  Collection<int, ImportRecord>  $mine
     * @param  array<string, ReviewState>  $states
     */
    private function one(Import $import, Collection $mine, array $states, ?string $issuer): ImportData
    {
        $counts = [];
        $totals = ['proposed' => 0, 'accepted' => 0, 'rejected' => 0];
        foreach ($this->handlers->ordered() as $handler) {
            $of = $mine->filter(static fn (ImportRecord $r): bool => $r->record_type === $handler->type());
            if ($of->isEmpty()) {
                continue;
            }
            $created = $of->filter(static fn (ImportRecord $r): bool => $r->outcome === Outcome::Created);
            $review = $created->countBy(static fn (ImportRecord $r): string => ($states[$r->record_id] ?? ReviewState::Accepted)->value);
            foreach ($totals as $state => $n) {
                $totals[$state] = $n + $review->get($state, 0);
            }
            $counts[] = new ImportTypeCountData(
                $handler->type(),
                $of->count(),
                $created->count(),
                $of->count() - $created->count(),
                new ImportReviewCountsData($review->get('proposed', 0), $review->get('accepted', 0), $review->get('rejected', 0)),
            );
        }

        $warned = [];
        $twins = [];
        foreach ($mine as $row) {
            foreach ($row->warnings as $warning) {
                if (str_starts_with($warning, self::DUPLICATE)) {
                    $twins[] = [$row, substr($warning, strlen(self::DUPLICATE))];
                } else {
                    $warned[$row->record_type->value."\0".$warning] = ($warned[$row->record_type->value."\0".$warning] ?? 0) + 1;
                }
            }
        }
        ksort($warned);
        $text = $this->ledger->describe(new Collection(array_map(static fn (array $t): ImportRecord => $t[0], $twins)));
        $proposed = $mine->contains(static fn (ImportRecord $r): bool => $r->outcome === Outcome::Created && ($states[$r->record_id] ?? null) === ReviewState::Proposed);
        $created = $mine->filter(static fn (ImportRecord $r): bool => $r->outcome === Outcome::Created)->count();

        return new ImportData(
            $import->code,
            $import->status,
            $import->source,
            $import->bundle_version,
            $import->bundle_sha256,
            $import->problems,
            $import->author->username,
            $import->author->kind->value,
            $import->author->kind === PrincipalKind::Agent ? $issuer : null,
            $import->created_at->toIso8601String(),
            $import->finished_at?->toIso8601String(),
            $proposed ? ReviewState::Proposed : ReviewState::Accepted,
            $mine->count(),
            $created,
            $mine->count() - $created,
            array_sum($warned) + count($twins),
            $import->rolled_back_at?->toIso8601String(),
            $import->rolledBackBy?->username,
            $counts,
            array_map(static function (int $n, string $key): ImportWarningData {
                [$type, $message] = explode("\0", $key, 2);

                return new ImportWarningData($message, $n, RecordType::from($type));
            }, $warned, array_keys($warned)),
            array_map(static fn (array $t): ImportDuplicateData => new ImportDuplicateData($t[0]->code, $t[1], $text[$t[0]->record_id] ?? ''), $twins),
            $import->version,
            $import->parser === null ? null : new ImportParserData($import->parser['name'], $import->parser['version'], $import->parser['options'], $import->parser['mapping_sha256']),
            new ImportReviewCountsData($totals['proposed'], $totals['accepted'], $totals['rejected']),
            $import->rolled_back_at === null ? 0 : $created,
        );
    }

    /**
     * The human who issued each Agent's latest token.
     *
     * @param  list<Import>  $imports
     * @return array<string, string>
     */
    private function issuers(array $imports): array
    {
        $agents = array_values(array_unique(array_map(static fn (Import $i): string => $i->author_id ?? '', $imports)));
        $out = [];
        foreach (AgentToken::query()->whereIn('principal_id', $agents)->with('issuer')->orderBy('created_at')->get() as $token) {
            $out[$token->principal_id] = $token->issuer->username;
        }

        return $out;
    }
}
