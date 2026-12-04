<?php

declare(strict_types=1);

namespace App\Imports;

/** The client-side parser a bundle header names, kept on the Import so a result can be reproduced. */
final readonly class Parser
{
    /** @param array<string, mixed>|null $options */
    public function __construct(
        public string $name,
        public string $version,
        public ?array $options = null,
        public ?string $mappingSha256 = null,
    ) {}

    /** @param array<array-key, mixed> $header a `parser` header object that already passed the schema */
    public static function fromHeader(array $header): self
    {
        $given = $header['options'] ?? null;
        $options = is_array($given) ? array_filter($given, is_string(...), ARRAY_FILTER_USE_KEY) : [];

        return new self(
            is_string($header['name'] ?? null) ? $header['name'] : '',
            is_string($header['version'] ?? null) ? $header['version'] : '',
            $options === [] ? null : $options,
            is_string($header['mapping_sha256'] ?? null) ? $header['mapping_sha256'] : null,
        );
    }

    /** @return array{name: string, version: string, options: array<string, mixed>|null, mapping_sha256: string|null} */
    public function toArray(): array
    {
        return ['name' => $this->name, 'version' => $this->version, 'options' => $this->options, 'mapping_sha256' => $this->mappingSha256];
    }
}
