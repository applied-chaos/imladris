<?php

declare(strict_types=1);

namespace App\Stix;

use App\Records\Tlp;

/** What a STIX export is asked to do: the Export Ceiling (the Incident default when null) and whether authors are named. */
final readonly class StixSettings
{
    public function __construct(public ?Tlp $ceiling = null, public bool $nameIndividuals = false) {}

    /** @param array<mixed> $input */
    public static function fromArray(array $input): self
    {
        return new self(is_string($input['ceiling'] ?? null) ? Tlp::tryFrom($input['ceiling']) : null, ($input['name_individuals'] ?? false) === true);
    }

    /** @return array<string, bool|string|null> */
    public function toArray(): array
    {
        return ['ceiling' => $this->ceiling?->value, 'name_individuals' => $this->nameIndividuals];
    }
}
