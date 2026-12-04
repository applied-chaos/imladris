<?php

declare(strict_types=1);

namespace App\Observations\Kinds;

final class NetworkKind extends KindDefinition
{
    public function rules(): array
    {
        return [
            'cidr' => ['required', 'string', static function (string $attribute, mixed $value, callable $fail): void {
                if (! is_string($value) || Cidr::network($value) === null) {
                    $fail('Not a CIDR range.');
                }
            }],
        ];
    }

    public function normalise(array $valid): array
    {
        $cidr = $valid['cidr'] ?? null;

        return ['cidr' => is_string($cidr) ? (Cidr::network($cidr) ?? $cidr) : ''];
    }

    public function key(array $details, ?string $hostId, ?string $targetId): string
    {
        return self::text($details['cidr'] ?? null);
    }

    public function display(array $details, ?string $hostCode, ?string $targetCode): string
    {
        return self::text($details['cidr'] ?? null);
    }
}
