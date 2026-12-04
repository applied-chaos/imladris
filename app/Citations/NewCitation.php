<?php

declare(strict_types=1);

namespace App\Citations;

/** A Citation as submitted: Evidence by code, or by hash when `sha256` is given (the code then only breaks a tie between copies). */
final readonly class NewCitation
{
    public function __construct(
        public string $evidence,
        public ?string $sha256 = null,
        public Stance $stance = Stance::Supports,
        public string $locator = '',
        public string $excerpt = '',
    ) {}

    /** @param array<mixed> $input */
    public static function fromInput(array $input): self
    {
        $stance = $input['stance'] ?? null;
        $sha256 = $input['sha256'] ?? null;
        $locator = $input['locator'] ?? '';
        $excerpt = $input['excerpt'] ?? '';

        return new self(
            is_string($input['evidence'] ?? null) ? $input['evidence'] : '',
            is_string($sha256) && $sha256 !== '' ? strtolower($sha256) : null,
            is_string($stance) ? Stance::from($stance) : Stance::Supports,
            is_string($locator) ? $locator : '',
            is_string($excerpt) ? $excerpt : '',
        );
    }

    /** @return array<string, array<int, mixed>> */
    public static function rules(string $prefix = ''): array
    {
        return [
            "{$prefix}evidence" => ['required', 'string', 'regex:/^EV-\d+$/'],
            "{$prefix}sha256" => ['nullable', 'string', 'regex:/^[0-9a-fA-F]{64}$/'],
            "{$prefix}stance" => ['sometimes', 'in:supports,refutes'],
            "{$prefix}locator" => ['nullable', 'string', 'max:500'],
            "{$prefix}excerpt" => ['nullable', 'string', 'max:5000'],
        ];
    }
}
