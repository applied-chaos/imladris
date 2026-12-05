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
            'ctime' => ['nullable', 'date', 'regex:'.self::OFFSET],
            'mtime' => ['nullable', 'date', 'regex:'.self::OFFSET],
            'atime' => ['nullable', 'date', 'regex:'.self::OFFSET],
            'mime_type' => ['nullable', 'string', 'max:255'],
            'imphash' => ['nullable', 'string', 'regex:/^[0-9a-fA-F]{32}$/'],
            'compile_time' => ['nullable', 'date', 'regex:'.self::OFFSET],
            'signer' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function references(): array
    {
        return ['host' => [Kind::Host]];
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
            'ctime' => self::instant($valid['ctime'] ?? null),
            'mtime' => self::instant($valid['mtime'] ?? null),
            'atime' => self::instant($valid['atime'] ?? null),
            'mime_type' => self::optionalText($valid['mime_type'] ?? null),
            'imphash' => self::lowerHex($valid['imphash'] ?? null),
            'compile_time' => self::instant($valid['compile_time'] ?? null),
            'signer' => self::optionalText($valid['signer'] ?? null),
        ];
    }

    public function check(array $details, array $refs): void
    {
        if (($details['sha256'] ?? null) === null && ($details['path'] ?? '') === '') {
            throw ValidationException::withMessages(['sha256' => ['A File needs a sha256 or a path.']]);
        }
        // Times describe one copy on one machine, so they mean nothing on a File that is only a hash.
        if (($refs['host'] ?? null) === null) {
            $errors = [];
            foreach (['ctime', 'mtime', 'atime'] as $field) {
                if (($details[$field] ?? null) !== null) {
                    $errors[$field] = ["A File's {$field} needs the Host it was read on."];
                }
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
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
        return self::lowerHex($value);
    }
}
