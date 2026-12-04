<?php

declare(strict_types=1);

namespace App\Stix;

/** A finished bundle and what the Export Ceiling held back while building it. */
final readonly class StixDocument
{
    /**
     * @param  array<string, mixed>  $bundle
     * @param  int  $omittedAboveCeiling  records left out because their marking is above the ceiling
     * @param  int  $citationsWithheld  Citations left out because their Evidence is Restricted or above the ceiling
     */
    public function __construct(public array $bundle, public int $objectCount, public int $omittedAboveCeiling, public int $citationsWithheld) {}

    public function json(): string
    {
        return json_encode($this->bundle, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }
}
