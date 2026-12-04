<?php

declare(strict_types=1);

namespace App\Imports;

use App\Incidents\Incident;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Models\Principal;
use App\Models\PrincipalKind;
use App\Records\Pap;
use App\Records\Tlp;

/** ADR 0019: a record's marking is the Incident default unless it says otherwise; only a Lead may loosen it. */
final class MarkingPolicy
{
    /**
     * @param  BundleRecord  $record  the bundle record, which may carry `tlp` and `pap`
     * @return array{tlp?: Tlp, pap?: Pap} the overrides to store; absent keys stay inherited
     *
     * @throws RecordError
     */
    public function overrides(Incident $incident, Principal $author, BundleRecord $record): array
    {
        $out = [];
        $tlp = ($value = $record->optionalString('tlp')) === null ? null : Tlp::from($value);
        $pap = ($value = $record->optionalString('pap')) === null ? null : Pap::from($value);
        if ($tlp !== null) {
            $this->guard('tlp', $tlp->value, $tlp->rank(), $incident->default_tlp->value, $incident->default_tlp->rank(), $incident, $author);
            $out['tlp'] = $tlp;
        }
        if ($pap !== null) {
            $this->guard('pap', $pap->value, $pap->rank(), $incident->default_pap->value, $incident->default_pap->rank(), $incident, $author);
            $out['pap'] = $pap;
        }

        return $out;
    }

    /** @throws RecordError */
    private function guard(string $field, string $value, int $rank, string $default, int $defaultRank, Incident $incident, Principal $author): void
    {
        if ($rank >= $defaultRank) {
            return;
        }
        $lead = $author->kind === PrincipalKind::Human && IncidentAccess::roleOf($author, $incident) === Role::Lead;
        if (! $lead) {
            throw new RecordError("{$field}: {$value} is looser than the Incident default {$default}; only a Lead may loosen a marking");
        }
    }
}
