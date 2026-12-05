<?php

declare(strict_types=1);

namespace App\Observations\Kinds;

final class EmailAddressKind extends KindDefinition
{
    /** Lenient on purpose: one `@`, no whitespace (IDN and unusual local parts occur in mail). 254 is the RFC 5321 limit for a forward path, and the address is the display name (a 255-character column). */
    public function rules(): array
    {
        return [
            'value' => ['required', 'string', 'regex:/^[^@\s]+@[^@\s]+$/u', 'max:254'],
            'display_name' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function normalise(array $valid): array
    {
        return [
            'value' => mb_strtolower(self::text($valid['value'] ?? null)),
            'display_name' => self::optionalText($valid['display_name'] ?? null),
        ];
    }

    public function key(array $details, ?string $hostId, ?string $targetId): string
    {
        return mb_strtolower(self::text($details['value'] ?? null));
    }

    public function display(array $details, ?string $hostCode, ?string $targetCode): string
    {
        return self::text($details['value'] ?? null);
    }
}
