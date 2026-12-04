<?php

declare(strict_types=1);

namespace App\Citations;

use App\Evidence\Evidence;
use App\Incidents\Incident;
use App\Models\Principal;
use Illuminate\Validation\ValidationException;

/** Adding Citations to claims. Only registered Evidence of the same Incident can be cited. */
final class Citations
{
    /** @throws ValidationException */
    public function add(Incident $incident, ClaimType $type, string $claimId, NewCitation $new, Principal $author, string $field = 'evidence'): Citation
    {
        $evidence = $this->resolve($incident, $new, $field);

        return Citation::query()->create([
            'incident_id' => $incident->id,
            'claim_type' => $type,
            'claim_id' => $claimId,
            'evidence_id' => $evidence->id,
            'stance' => $new->stance,
            'locator' => $new->locator,
            'excerpt' => $new->excerpt,
            'author_id' => $author->id,
        ]);
    }

    /** @throws ValidationException */
    private function resolve(Incident $incident, NewCitation $new, string $field): Evidence
    {
        $query = Evidence::query()->where('incident_id', $incident->id);
        $found = $new->sha256 === null
            ? (clone $query)->where('code', $new->evidence)->first()
            : (clone $query)->where('sha256', $new->sha256)->orderByRaw('code = ? desc', [$new->evidence])->orderBy('code')->first();

        if ($found === null) {
            throw ValidationException::withMessages([$field => [$new->sha256 === null
                ? "{$new->evidence} is not Evidence in this Incident."
                : "No Evidence in this Incident has sha256 {$new->sha256} (cited as {$new->evidence})."]]);
        }
        if (! (clone $query)->citable()->whereKey($found->id)->exists()) {
            throw ValidationException::withMessages([$field => ["{$found->code} is {$found->status->value}; only registered Evidence can be cited."]]);
        }

        return $found;
    }
}
