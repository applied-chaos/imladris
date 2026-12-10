<?php

declare(strict_types=1);

namespace App\Revisions;

/** The full typed content of one Revision. It is stored as JSON, so `fromArray(toArray())` must give back an equal payload. */
interface RevisionPayload
{
    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): static;

    /** @return array<string, mixed> */
    public function toArray(): array;
}
