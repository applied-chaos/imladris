<?php

declare(strict_types=1);

namespace App\Ocsf;

/** One OCSF event class of the pinned version, as listed in the vendored manifest. */
final readonly class OcsfClass
{
    /** @param array{message: string, since: string, superseded_by: list<string>}|null $deprecated */
    public function __construct(
        public int $uid,
        public string $name,
        public string $caption,
        public string $category,
        public string $categoryName,
        public ?array $deprecated,
    ) {}
}
