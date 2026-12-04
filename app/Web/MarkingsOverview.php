<?php

declare(strict_types=1);

namespace App\Web;

use App\Data\MarkingRowData;
use App\Evidence\Evidence;
use App\Evidence\EvidenceAccess;
use App\Findings\Finding;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Observations\Observation;
use App\Observations\Relationship;
use App\Observations\Verdict;
use App\Records\Record;
use App\ReferenceData\ReferenceLink;
use App\Review\ReviewKind;
use App\Timeline\ClockSkew;
use App\Timeline\Event;
use Illuminate\Database\Eloquent\Builder;

/** The records of one Incident that carry their own TLP or PAP, and how many follow the default. */
final class MarkingsOverview
{
    /**
     * @return array{rows: list<MarkingRowData>, inheriting: int}
     */
    public static function for(Incident $incident, Principal $reader): array
    {
        $models = [Evidence::class, ...array_map(static fn (ReviewKind $k): string => $k->model(), ReviewKind::cases())];
        $rows = [];
        $inheriting = 0;
        foreach ($models as $model) {
            /** @var Builder<Record> $query */
            $query = $model::query()->where('incident_id', $incident->id);
            $overridden = (clone $query)->where(static fn (Builder $q): Builder => $q->whereNotNull('tlp')->orWhereNotNull('pap'))->get();
            $inheriting += (clone $query)->whereNull('tlp')->whereNull('pap')->count();
            $hidden = $model === Evidence::class ? EvidenceAccess::hiddenFrom($reader, array_values(array_map(static fn (Record $r): string => $r->id, $overridden->all()))) : [];
            foreach ($overridden as $record) {
                $rows[] = self::row($incident, $record, in_array($record->id, $hidden, true));
            }
        }
        usort($rows, static fn (MarkingRowData $a, MarkingRowData $b): int => strnatcmp($a->code, $b->code));

        return ['rows' => $rows, 'inheriting' => $inheriting];
    }

    private static function row(Incident $incident, Record $record, bool $hidden): MarkingRowData
    {
        $tlp = $record->tlp;
        $pap = $record->pap;

        return new MarkingRowData(
            self::code($record),
            self::type($record),
            $hidden ? null : self::label($record),
            $tlp ?? $incident->default_tlp,
            $pap ?? $incident->default_pap,
            $tlp === null,
            $pap === null,
            $record->version,
        );
    }

    private static function code(Record $record): string
    {
        $code = $record->getAttribute('code');
        assert(is_string($code));

        return $code;
    }

    private static function type(Record $record): string
    {
        return match (true) {
            $record instanceof Evidence => 'Evidence',
            $record instanceof Finding => 'Finding',
            $record instanceof Observation => 'Observation',
            $record instanceof Event => 'Event',
            $record instanceof ClockSkew => 'Clock Skew',
            $record instanceof Relationship => 'Relationship',
            $record instanceof Verdict => 'Verdict',
            $record instanceof ReferenceLink => 'Reference Link',
            default => 'Record',
        };
    }

    private static function label(Record $record): ?string
    {
        return match (true) {
            $record instanceof Evidence => $record->title,
            $record instanceof Finding => $record->statement,
            $record instanceof Observation => $record->name,
            $record instanceof Event => $record->description,
            $record instanceof ClockSkew => $record->label(),
            default => null,
        };
    }
}
