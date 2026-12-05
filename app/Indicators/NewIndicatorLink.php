<?php

declare(strict_types=1);

namespace App\Indicators;

/** A link as submitted: an Observation code of the Incident, or a Reference Data code or ATT&CK id. */
final readonly class NewIndicatorLink
{
    public function __construct(public IndicatorRelation $relation, public string $code) {}

    /** @param array<mixed> $input validated */
    public static function fromInput(array $input): self
    {
        $code = $input['code'] ?? '';

        return new self(IndicatorRelation::from(is_string($input['relation'] ?? null) ? $input['relation'] : ''), is_string($code) ? $code : '');
    }
}
