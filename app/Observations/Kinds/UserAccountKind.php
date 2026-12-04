<?php

declare(strict_types=1);

namespace App\Observations\Kinds;

final class UserAccountKind extends KindDefinition
{
    public function rules(): array
    {
        return [
            'account_type' => ['required', 'string', 'max:255'],
            'login' => ['required', 'string', 'max:255'],
        ];
    }

    public function normalise(array $valid): array
    {
        return [
            'account_type' => self::text($valid['account_type'] ?? null),
            'login' => self::text($valid['login'] ?? null),
        ];
    }

    public function key(array $details, ?string $hostId, ?string $targetId): string
    {
        return mb_strtolower(self::text($details['account_type'] ?? null)).'|'.mb_strtolower(self::text($details['login'] ?? null));
    }

    public function display(array $details, ?string $hostCode, ?string $targetCode): string
    {
        return self::text($details['login'] ?? null);
    }
}
