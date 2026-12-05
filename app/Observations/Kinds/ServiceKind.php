<?php

declare(strict_types=1);

namespace App\Observations\Kinds;

use App\Observations\Kind;

final class ServiceKind extends KindDefinition
{
    public function rules(): array
    {
        return [
            'protocol' => ['required', 'in:tcp,udp'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'product' => ['nullable', 'string', 'max:255'],
            'product_version' => ['nullable', 'string', 'max:255'],
            'host' => ['nullable', 'string', 'regex:/^[A-Z]{2}-\d+$/'],
            'software' => ['nullable', 'string', 'regex:/^SW-\d+$/'],
        ];
    }

    public function references(): array
    {
        return ['host' => ReferenceField::to(Kind::Host), 'software' => ReferenceField::to(Kind::Software)];
    }

    public function normalise(array $valid): array
    {
        return [
            'protocol' => self::text($valid['protocol'] ?? null),
            'port' => self::optionalInt($valid['port'] ?? null),
            'product' => self::text($valid['product'] ?? null),
            'product_version' => self::text($valid['product_version'] ?? null),
        ];
    }

    public function key(array $details, ?string $hostId, ?string $targetId): string
    {
        return ($hostId ?? '-').'|'.self::text($details['protocol'] ?? null).'|'.self::optionalInt($details['port'] ?? null);
    }

    public function display(array $details, ?string $hostCode, ?string $targetCode): string
    {
        return self::optionalInt($details['port'] ?? null).'/'.self::text($details['protocol'] ?? null);
    }
}
