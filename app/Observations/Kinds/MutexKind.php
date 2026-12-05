<?php

declare(strict_types=1);

namespace App\Observations\Kinds;

use App\Observations\Kind;

final class MutexKind extends KindDefinition
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:1000'],
            'host' => ['nullable', 'string', 'regex:/^[A-Z]{2}-\d+$/'],
        ];
    }

    public function references(): array
    {
        return ['host' => ReferenceField::to(Kind::Host)];
    }

    public function normalise(array $valid): array
    {
        return ['name' => self::text($valid['name'] ?? null)];
    }

    /** Case is kept: Windows mutex names are case-sensitive. */
    public function key(array $details, ?string $hostId, ?string $targetId): string
    {
        $name = self::text($details['name'] ?? null);

        return $hostId === null ? $name : "{$hostId}|{$name}";
    }

    public function display(array $details, ?string $hostCode, ?string $targetCode): string
    {
        return self::text($details['name'] ?? null);
    }
}
