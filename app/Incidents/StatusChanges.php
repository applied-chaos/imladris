<?php

declare(strict_types=1);

namespace App\Incidents;

use App\Models\Principal;
use App\Records\StaleRecord;
use App\Retention\RetentionPeriods;
use App\Retention\RetentionYears;
use App\Timeline\EventKind;
use App\Timeline\Events;
use App\Timeline\NewEvent;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Moves an Incident between statuses (closing and reopening included) and records each move as an Event. */
final class StatusChanges
{
    public function __construct(private readonly Events $events, private readonly RetentionPeriods $retention) {}

    /**
     * @throws StaleRecord
     * @throws ValidationException
     */
    public function change(Incident $incident, int $version, IncidentStatus $to, string $reason, Principal $author, ?RetentionYears $years = null): Incident
    {
        return DB::transaction(function () use ($incident, $version, $to, $reason, $author, $years): Incident {
            $stored = Incident::query()->whereKey($incident->id)->lockForUpdate()->firstOrFail();
            if ($stored->version !== $version) {
                throw new StaleRecord($stored);
            }
            if ($stored->status === $to) {
                throw ValidationException::withMessages(['status' => ["{$stored->code} is already {$to->value}."]]);
            }

            $description = StatusChangeText::compose($stored->status, $to, $reason);
            $changed = $stored->change($version, ['status' => $to], $author);
            if ($to === IncidentStatus::Closed) {
                $this->retention->start($changed, $years, $author);
            } elseif ($stored->status === IncidentStatus::Closed) {
                $this->retention->end($changed, $author);
            }
            $this->events->record($changed, new NewEvent($description, CarbonImmutable::now(), kind: EventKind::IncidentStatus, title: StatusChangeText::title($stored->status, $to)), $author);

            return $changed;
        });
    }
}
