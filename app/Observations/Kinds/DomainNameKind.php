<?php

declare(strict_types=1);

namespace App\Observations\Kinds;

use App\Observations\InfrastructureType;

final class DomainNameKind extends KindDefinition
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', static function (string $attribute, mixed $value, callable $fail): void {
                $name = is_string($value) ? self::canonical($value) : '';
                $labels = explode('.', $name);
                $valid = $name !== '' && strlen($name) <= 253
                    && array_reduce($labels, static fn (bool $ok, string $label): bool => $ok && preg_match('/^(?!-)[a-z0-9_-]{1,63}(?<!-)$/', $label) === 1, true);
                if (! $valid) {
                    $fail('Not a valid DNS name.');
                }
            }],
            ...InfrastructureType::rules(),
        ];
    }

    public function normalise(array $valid): array
    {
        $name = $valid['name'] ?? null;

        return ['name' => is_string($name) ? self::canonical($name) : '', ...InfrastructureType::normalise($valid)];
    }

    public function key(array $details, ?string $hostId, ?string $targetId): string
    {
        return self::text($details['name'] ?? null);
    }

    public function display(array $details, ?string $hostCode, ?string $targetCode): string
    {
        return self::text($details['name'] ?? null);
    }

    private static function canonical(string $name): string
    {
        return rtrim(mb_strtolower(trim($name)), '.');
    }
}
