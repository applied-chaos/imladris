<?php

declare(strict_types=1);

namespace App\Observations\Kinds;

final class AutonomousSystemKind extends KindDefinition
{
    public function rules(): array
    {
        return [
            'number' => ['required', 'integer', 'min:0', 'max:4294967295'],
            'name' => ['nullable', 'string', 'max:255'],
            'rir' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function normalise(array $valid): array
    {
        return [
            'number' => self::optionalInt($valid['number'] ?? null) ?? 0,
            'name' => self::optionalText($valid['name'] ?? null),
            'rir' => self::optionalText($valid['rir'] ?? null),
        ];
    }

    public function key(array $details, ?string $hostId, ?string $targetId): string
    {
        return (string) self::optionalInt($details['number'] ?? null);
    }

    public function display(array $details, ?string $hostCode, ?string $targetCode): string
    {
        return 'AS'.self::optionalInt($details['number'] ?? null);
    }
}
