<?php

declare(strict_types=1);

namespace App\Records;

use App\Evidence\Evidence;
use App\Incidents\Incident;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Models\Principal;
use App\Models\PrincipalKind;
use App\Review\Reviews;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** TLP and PAP of a record: its own override or the Incident default, and the one way to change them (ADR 0019). */
final class Markings
{
    public function __construct(private readonly Reviews $reviews) {}

    public static function tlp(Record $record, Incident $incident): Tlp
    {
        return $record->tlp ?? $incident->default_tlp;
    }

    public static function pap(Record $record, Incident $incident): Pap
    {
        return $record->pap ?? $incident->default_pap;
    }

    /**
     * Effective markings of records of one or more Incidents, with one query for the Incident defaults.
     *
     * @param  iterable<Record>  $records
     * @return array<string, Marking> by record id
     */
    public static function of(iterable $records): array
    {
        $list = [...$records];
        $ids = array_values(array_unique(array_map(static fn (Record $r): string => (string) $r->getAttribute('incident_id'), $list)));
        $incidents = Incident::query()->whereIn('id', $ids)->get()->keyBy('id');

        $out = [];
        foreach ($list as $record) {
            $incident = $incidents->get($record->getAttribute('incident_id'));
            assert($incident instanceof Incident);
            $out[$record->id] = new Marking(self::tlp($record, $incident), self::pap($record, $incident));
        }

        return $out;
    }

    public static function mayLoosen(Incident $incident, Principal $who): bool
    {
        return $who->kind === PrincipalKind::Human && IncidentAccess::roleOf($who, $incident) === Role::Lead;
    }

    /** @throws NotFoundHttpException */
    public function find(Incident $incident, string $code): Record
    {
        if (str_starts_with($code, 'EV-')) {
            return Evidence::query()->where('incident_id', $incident->id)->where('code', $code)->first()
                ?? throw new NotFoundHttpException('Record not found');
        }

        return $this->reviews->find($incident, $code)->record;
    }

    /**
     * Sets overrides on a record; only a Lead may make either one looser than it is now.
     *
     * @throws MarkingRefused
     * @throws StaleRecord
     */
    public function change(Incident $incident, Record $record, int $version, ?Tlp $tlp, ?Pap $pap, Principal $by): Record
    {
        return DB::transaction(function () use ($incident, $record, $version, $tlp, $pap, $by): Record {
            $stored = $record::query()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
            if ($stored->version !== $version) {
                throw new StaleRecord($stored);
            }
            $loosens = ($tlp !== null && $tlp->rank() < self::tlp($stored, $incident)->rank())
                || ($pap !== null && $pap->rank() < self::pap($stored, $incident)->rank());
            if ($loosens && ! self::mayLoosen($incident, $by)) {
                throw new MarkingRefused('Only a Lead may loosen a marking');
            }

            return $stored->change($version, array_filter(['tlp' => $tlp, 'pap' => $pap], static fn (Tlp|Pap|null $v): bool => $v !== null), $by);
        });
    }
}
