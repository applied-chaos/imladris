<?php

declare(strict_types=1);

namespace App\Incidents;

use App\Models\Principal;
use App\Records\StaleRecord;
use App\Timeline\EventKind;
use App\Timeline\Events;
use App\Timeline\NewEvent;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Moves an Incident between statuses (closing and reopening included) and records each move as an Event. */
final class StatusChanges
{
    public function __construct(private readonly Events $events) {}

    /**
     * @throws StaleRecord
     * @throws ValidationException
     */
    public function change(Incident $incident, int $version, IncidentStatus $to, string $reason, Principal $author): Incident
    {
        return DB::transaction(function () use ($incident, $version, $to, $reason, $author): Incident {
            $stored = Incident::query()->whereKey($incident->id)->lockForUpdate()->firstOrFail();
            if ($stored->version !== $version) {
                throw new StaleRecord($stored);
            }
            if ($stored->status === $to) {
                throw ValidationException::withMessages(['status' => ["{$stored->code} is already {$to->value}."]]);
            }

            $description = "Incident status changed from {$stored->status->value} to {$to->value}".($reason === '' ? '' : ": {$reason}");
            $changed = $stored->change($version, ['status' => $to], $author);
            $this->events->record($changed, new NewEvent($description, CarbonImmutable::now(), kind: EventKind::IncidentStatus), $author);

            return $changed;
        });
    }
}
