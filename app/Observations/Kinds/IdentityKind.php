<?php

declare(strict_types=1);

namespace App\Observations\Kinds;

final class IdentityKind extends KindDefinition
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'identity_class' => ['nullable', 'in:individual,group,system,organization,class,unspecified'],
        ];
    }

    public function normalise(array $valid): array
    {
        return [
            'name' => self::text($valid['name'] ?? null),
            'identity_class' => self::optionalText($valid['identity_class'] ?? null) ?? 'unspecified',
        ];
    }

    public function key(array $details, ?string $hostId, ?string $targetId): string
    {
        return self::text($details['identity_class'] ?? null).'|'.mb_strtolower(self::text($details['name'] ?? null));
    }

    public function display(array $details, ?string $hostCode, ?string $targetCode): string
    {
        return self::text($details['name'] ?? null);
    }
}
