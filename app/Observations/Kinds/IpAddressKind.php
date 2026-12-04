<?php

declare(strict_types=1);

namespace App\Observations\Kinds;

final class IpAddressKind extends KindDefinition
{
    public function rules(): array
    {
        return [
            'address' => ['required', 'string', static function (string $attribute, mixed $value, callable $fail): void {
                if (! is_string($value) || Cidr::address($value) === null) {
                    $fail('Not an IPv4 or IPv6 address.');
                }
            }],
        ];
    }

    public function normalise(array $valid): array
    {
        $address = $valid['address'] ?? null;

        return ['address' => is_string($address) ? (Cidr::address($address) ?? $address) : ''];
    }

    public function key(array $details, ?string $hostId, ?string $targetId): string
    {
        return self::text($details['address'] ?? null);
    }

    public function display(array $details, ?string $hostCode, ?string $targetCode): string
    {
        return self::text($details['address'] ?? null);
    }
}
