<?php

declare(strict_types=1);

namespace App\Imports;

use App\Findings\Support\Node;
use App\Findings\Support\Supporter;
use App\Findings\Support\SupportGraphLoader;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Records\ReviewState;
use Illuminate\Support\Facades\DB;

/**
 * Accepts the proposed claims an Import created, as far as their Support allows: Verdicts, Reference Links and Findings must be
 * Supported, the rest are accepted outright. Accepting one claim can support another, so it repeats until nothing more moves.
 */
final class AcceptImport
{
    public function __construct(
        private readonly RecordHandlers $handlers,
        private readonly ImportLedger $ledger,
        private readonly SupportGraphLoader $loader,
        private readonly Supporter $supporter,
    ) {}

    /** @return array{accepted: list<string>, skipped: list<array{code: string, reason: string}>} */
    public function __invoke(Incident $incident, Import $import, Principal $by): array
    {
        return DB::transaction(function () use ($incident, $import, $by): array {
            $rows = $this->ledger->rows([$import->id])->filter(static fn (ImportRecord $r): bool => $r->outcome === Outcome::Created);
            $states = $this->ledger->states($rows);
            $gone = $this->ledger->tombstoned($rows);
            $pending = $rows->filter(static fn (ImportRecord $r): bool => ($states[$r->record_id] ?? null) === ReviewState::Proposed && ! isset($gone[$r->record_id]))->values()->all();

            $accepted = [];
            for ($pass = 0; $pass <= count($pending) && $pending !== []; $pass++) {
                $graph = $this->loader->load($incident, []);
                $moved = false;
                foreach ($pending as $i => $row) {
                    $handler = $this->handlers->for($row->record_type);
                    $node = $handler->supportNode();
                    if ($node !== null && ! $this->supporter->evaluate($graph, new Node($node, $row->record_id))->supported) {
                        continue;
                    }
                    $record = $handler->model()::query()->findOrFail($row->record_id);
                    $record->change($record->version, ['review_state' => ReviewState::Accepted], $by);
                    $accepted[] = $row->code;
                    unset($pending[$i]);
                    $moved = true;
                }
                if (! $moved) {
                    break;
                }
            }

            $graph = $this->loader->load($incident, []);
            $skipped = [];
            foreach ($pending as $row) {
                $node = $this->handlers->for($row->record_type)->supportNode();
                $support = $node === null ? null : $this->supporter->evaluate($graph, new Node($node, $row->record_id));
                $skipped[] = ['code' => $row->code, 'reason' => $support === null ? 'not accepted' : ($support->problems[0]->detail ?? $support->state->value)];
            }

            return ['accepted' => $accepted, 'skipped' => $skipped];
        });
    }
}
