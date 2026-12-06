<?php

declare(strict_types=1);

namespace App\Imports;

use App\Incidents\Incident;
use App\Models\Principal;
use App\Records\ReviewState;
use App\Review\Reviews;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Accepts an Import's proposed claims through `Reviews`; repeats because accepting one claim can give another its Support. */
final class AcceptImport
{
    public function __construct(private readonly ImportLedger $ledger, private readonly Reviews $reviews) {}

    /** @return list<string> codes of the Import's claims still proposed */
    public function pending(Import $import): array
    {
        $rows = $this->ledger->rows([$import->id])->filter(static fn (ImportRecord $r): bool => $r->outcome === Outcome::Created);
        $states = $this->ledger->states($rows);
        $gone = $this->ledger->tombstoned($rows);

        return array_values(array_map(
            static fn (ImportRecord $r): string => $r->code,
            $rows->filter(static fn (ImportRecord $r): bool => ($states[$r->record_id] ?? null) === ReviewState::Proposed && ! isset($gone[$r->record_id]))->all(),
        ));
    }

    /**
     * @param  list<string>  $pending
     * @param  (callable(int): void)|null  $progress  called with the number accepted so far after each claim
     * @return array{accepted: list<string>, skipped: list<array{code: string, reason: string}>}
     */
    public function __invoke(Incident $incident, Import $import, Principal $by, array $pending, ?callable $progress = null): array
    {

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
                if ($progress !== null) {
                    $progress(count($accepted));
                }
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
