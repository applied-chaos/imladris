<?php

declare(strict_types=1);

namespace App\Imports;

use App\Incidents\Incident;
use App\Models\Principal;
use App\Records\ReviewState;
use App\Review\Reviews;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Accepts the proposed claims an Import created through the review queue's own rules (`Reviews`), so each decision is audited
 * with the reviewer and a claim that is not Supported stays proposed. Accepting one claim can support another, so it repeats
 * until nothing more moves.
 */
final class AcceptImport
{
    public function __construct(private readonly ImportLedger $ledger, private readonly Reviews $reviews) {}

    /** @return array{accepted: list<string>, skipped: list<array{code: string, reason: string}>} */
    public function __invoke(Incident $incident, Import $import, Principal $by): array
    {
        $rows = $this->ledger->rows([$import->id])->filter(static fn (ImportRecord $r): bool => $r->outcome === Outcome::Created);
        $states = $this->ledger->states($rows);
        $gone = $this->ledger->tombstoned($rows);
        $pending = array_values(array_map(
            static fn (ImportRecord $r): string => $r->code,
            $rows->filter(static fn (ImportRecord $r): bool => ($states[$r->record_id] ?? null) === ReviewState::Proposed && ! isset($gone[$r->record_id]))->all(),
        ));

        $accepted = [];
        $why = [];
        do {
            $moved = false;
            foreach ($pending as $i => $code) {
                try {
                    DB::transaction(fn () => $this->reviews->accept($incident, $by, [$code], "Accepted with {$import->code}"));
                } catch (ConflictHttpException $e) {
                    $why[$code] = $e->getMessage();

                    continue;
                }
                $accepted[] = $code;
                unset($pending[$i]);
                $moved = true;
            }
        } while ($moved && $pending !== []);

        return [
            'accepted' => $accepted,
            'skipped' => array_map(static fn (string $code): array => ['code' => $code, 'reason' => $why[$code] ?? 'not accepted'], array_values($pending)),
        ];
    }
}
