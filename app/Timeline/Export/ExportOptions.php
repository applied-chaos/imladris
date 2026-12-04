<?php

declare(strict_types=1);

namespace App\Timeline\Export;

use App\Records\Tlp;

/** What an export includes beyond the filter and columns. */
final readonly class ExportOptions
{
    public function __construct(
        public bool $includeOriginal = false,
        public bool $includeCitations = true,
        public bool $includeProposed = true,
        public ?Tlp $ceiling = null,
    ) {}

    /** @param array<mixed> $input */
    public static function fromArray(array $input): self
    {
        return new self(($input['include_original'] ?? false) === true, ($input['include_citations'] ?? true) !== false, ($input['include_proposed'] ?? true) !== false, is_string($input['ceiling'] ?? null) ? Tlp::tryFrom($input['ceiling']) : null);
    }

    /** @return array<string, bool|string|null> */
    public function toArray(): array
    {
        return ['include_original' => $this->includeOriginal, 'include_citations' => $this->includeCitations, 'include_proposed' => $this->includeProposed, 'ceiling' => $this->ceiling?->value];
    }
}
