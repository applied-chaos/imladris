<?php

declare(strict_types=1);

namespace App\Web;

use App\Data\MarkingRowData;
use App\Evidence\EvidenceAccess;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Records\MarkedType;
use App\Records\Record;
use Illuminate\Database\Eloquent\Builder;

/** Every record of one Incident that carries TLP and PAP, with its effective markings and whether each is its own or inherited. */
final class MarkingsOverview
{
    /**
     * @return array{rows: list<MarkingRowData>, inheriting: int}
     */
    public function for(Incident $incident, Principal $reader): array
    {
        $rows = [];
        $inheriting = 0;
        foreach (MarkedType::cases() as $type) {
            /** @var Builder<Record> $query */
            $query = $type->model()::query()->where('incident_id', $incident->id);
            $records = $query->get();
            $inheriting += $records->filter(static fn (Record $r): bool => $r->tlp === null && $r->pap === null)->count();
            $hidden = $type === MarkedType::Evidence ? EvidenceAccess::hiddenFrom($reader, array_values($records->map(static fn (Record $r): string => $r->id)->all())) : [];
            foreach ($records as $record) {
                $rows[] = $this->row($incident, $type, $record, in_array($record->id, $hidden, true));
            }
        }
        usort($rows, static fn (MarkingRowData $a, MarkingRowData $b): int => strnatcmp($a->code, $b->code));

        return ['rows' => $rows, 'inheriting' => $inheriting];
    }

    private function row(Incident $incident, MarkedType $type, Record $record, bool $hidden): MarkingRowData
    {
        $code = $record->getAttribute('code');
        assert(is_string($code));

        return new MarkingRowData(
            $code,
            $type,
            $type->label(),
            $hidden ? null : $type->describe($record),
            $record->tlp ?? $incident->default_tlp,
            $record->pap ?? $incident->default_pap,
            $record->tlp === null,
            $record->pap === null,
            $record->version,
        );
    }
}
