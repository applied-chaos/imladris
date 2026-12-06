<?php

declare(strict_types=1);

namespace App\Imports;

use App\Incidents\Incident;
use App\Models\Principal;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Date;
use LogicException;
use Throwable;

/** Starts and runs accepts of an Import. Small ones finish in the request; large ones are queued. One run is in flight per Import. */
final class AcceptRuns
{
    public function __construct(private readonly AcceptImport $accepting) {}

    public function latest(Import $import): ?ImportAcceptRun
    {
        return ImportAcceptRun::query()->where('import_id', $import->id)->latest('created_at')->latest('id')->first();
    }

    /** Returns the run in flight when there is one, so a repeated request is idempotent. */
    public function start(Incident $incident, Import $import, Principal $by): ImportAcceptRun
    {
        if (($existing = $this->inFlight($import)) !== null) {
            return $existing;
        }

        try {
            $run = ImportAcceptRun::query()->create([
                'incident_id' => $incident->id,
                'import_id' => $import->id,
                'requested_by' => $by->id,
                'status' => ImportRunStatus::Running,
            ]);
        } catch (UniqueConstraintViolationException) {
            return $this->inFlight($import) ?? throw new LogicException('Accept run vanished');
        }

        try {
            $pending = $this->accepting->pending($import);
            $run->update(['total' => count($pending)]);
            if (count($pending) > config()->integer('imports.accept_inline_max')) {
                $run->update(['status' => ImportRunStatus::Queued]);
                RunAccept::dispatch($run->id);

                return $run;
            }

            return $this->execute($run, $pending);
        } catch (Throwable $e) {
            $this->fail($run->id, 'The accept failed: '.$e->getMessage());

            throw $e;
        }
    }

    /** @phpstan-impure */
    private function inFlight(Import $import): ?ImportAcceptRun
    {
        return ImportAcceptRun::query()->where('import_id', $import->id)->whereIn('status', [ImportRunStatus::Queued, ImportRunStatus::Running])->first();
    }

    /** @param list<string>|null $pending */
    public function execute(ImportAcceptRun $run, ?array $pending = null): ImportAcceptRun
    {
        $import = Import::query()->findOrFail($run->import_id);
        $incident = Incident::query()->findOrFail($run->incident_id);
        $by = Principal::query()->findOrFail($run->requested_by);
        $run->update(['status' => ImportRunStatus::Running]);
        $pending ??= $this->accepting->pending($import);
        if ($run->total !== count($pending)) {
            $run->update(['total' => count($pending)]);
        }

        $result = ($this->accepting)($incident, $import, $by, $pending, static function (int $done) use ($run): void {
            ImportAcceptRun::query()->whereKey($run->id)->update(['done' => $done]);
        });
        $run->update([
            'status' => ImportRunStatus::Succeeded,
            'done' => count($result['accepted']),
            'accepted' => $result['accepted'],
            'skipped' => $result['skipped'],
            'finished_at' => Date::now(),
        ]);

        return $run;
    }

    /** Marks a run that stopped partway; claims already accepted stay accepted (each is its own transaction), counted in `done`. */
    public function fail(string $runId, string $problem): void
    {
        $run = ImportAcceptRun::query()->find($runId);
        if ($run === null || $run->status->finished()) {
            return;
        }
        $run->update(['status' => ImportRunStatus::Failed, 'problems' => [$problem], 'finished_at' => Date::now()]);
    }
}
