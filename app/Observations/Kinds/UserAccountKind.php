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
            'user_id' => ['nullable', 'string', 'max:255'],
            'display_name' => ['nullable', 'string', 'max:255'],
            'is_privileged' => ['nullable', 'boolean'],
            'is_service_account' => ['nullable', 'boolean'],
            'account_created' => ['nullable', 'date', 'regex:'.self::OFFSET],
            'account_last_login' => ['nullable', 'date', 'regex:'.self::OFFSET],
        ];
    }

    public function normalise(array $valid): array
    {
        return [
            'account_type' => self::text($valid['account_type'] ?? null),
            'login' => self::text($valid['login'] ?? null),
            'user_id' => self::userId($valid['user_id'] ?? null),
            'display_name' => self::optionalText($valid['display_name'] ?? null),
            'is_privileged' => self::optionalBool($valid['is_privileged'] ?? null),
            'is_service_account' => self::optionalBool($valid['is_service_account'] ?? null),
            'account_created' => self::instant($valid['account_created'] ?? null),
            'account_last_login' => self::instant($valid['account_last_login'] ?? null),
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

    private static function userId(mixed $value): ?string
    {
        $id = self::optionalText($value);

        return $id !== null && preg_match('/^s-\d/i', $id) === 1 ? strtoupper($id) : $id;
    }
}
