<?php

declare(strict_types=1);

namespace App\Observations\Kinds;

use App\Observations\Kind;
use Illuminate\Validation\ValidationException;

final class FileKind extends KindDefinition
{
    public function rules(): array
    {
        return [
            'name' => ['nullable', 'string', 'max:255'],
            'path' => ['nullable', 'string', 'max:1000'],
            'sha256' => ['nullable', 'string', 'regex:/^[0-9a-fA-F]{64}$/'],
            'sha1' => ['nullable', 'string', 'regex:/^[0-9a-fA-F]{40}$/'],
            'md5' => ['nullable', 'string', 'regex:/^[0-9a-fA-F]{32}$/'],
            'size_bytes' => ['nullable', 'integer', 'min:0'],
            'host' => ['nullable', 'string', 'regex:/^[A-Z]{2}-\d+$/'],
        ];
    }

    public function references(): array
    {
        return ['host' => ReferenceField::to(Kind::Host)];
    }

    public function normalise(array $valid): array
    {
        return [
            'name' => self::text($valid['name'] ?? null),
            'path' => self::text($valid['path'] ?? null),
            'sha256' => self::lower($valid['sha256'] ?? null),
            'sha1' => self::lower($valid['sha1'] ?? null),
            'md5' => self::lower($valid['md5'] ?? null),
            'size_bytes' => self::optionalInt($valid['size_bytes'] ?? null),
        ];
    }

    public function check(array $details, array $refs): void
    {
        if (($details['sha256'] ?? null) === null && ($details['path'] ?? '') === '') {
            throw ValidationException::withMessages(['sha256' => ['A File needs a sha256 or a path.']]);
        }
    }

    public function key(array $details, ?string $hostId, ?string $targetId): string
    {
        return self::optionalText($details['sha256'] ?? null) ?? ($hostId ?? '-').'|'.self::text($details['path'] ?? null);
    }

    public function display(array $details, ?string $hostCode, ?string $targetCode): string
    {
        $name = self::text($details['name'] ?? null);
        $path = str_replace('\\', '/', self::text($details['path'] ?? null));

        return $name !== '' ? $name : ($path !== '' ? basename($path) : self::text($details['sha256'] ?? null));
    }

    private static function lower(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? strtolower($value) : null;
    }
}
