<?php

declare(strict_types=1);

namespace App\Actions;

/** A target as submitted: an Observation code of the Incident, or a Reference Data code, ATT&CK id or CVE id. */
final readonly class NewActionTarget
{
    public function __construct(public ActionRelation $relation, public string $code) {}

    /** @param array<mixed> $input validated */
    public static function fromInput(array $input): self
    {
        $code = $input['code'] ?? '';

        return new self(ActionRelation::from(is_string($input['relation'] ?? null) ? $input['relation'] : ''), is_string($code) ? $code : '');
    }
}
