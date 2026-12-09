<?php

declare(strict_types=1);

namespace App\Assertions;

use RuntimeException;

/** The vendored MITRE ATT&CK Enterprise technique list (active techniques only); validation never calls the network. A new release is a new file and `VERSION`; written Assertions keep their ids. */
final class MitreTechniques
{
    public const string VERSION = '20.1';

    /** @var array<string, array{name: string, tactics: list<string>}>|null */
    private static ?array $techniques = null;

    /** @return array<string, array{name: string, tactics: list<string>}> by id such as `T1021.001` */
    public static function all(): array
    {
        if (self::$techniques === null) {
            $path = resource_path('mitre/enterprise-attack-'.self::VERSION.'.json');
            $document = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
            if (! is_array($document) || ! is_array($document['techniques'] ?? null)) {
                throw new RuntimeException("{$path} holds no techniques.");
            }
            /** @var array<string, array{name: string, tactics: list<string>}> $techniques */
            $techniques = $document['techniques'];
            self::$techniques = $techniques;
        }

        return self::$techniques;
    }

    public static function name(string $id): ?string
    {
        return self::all()[$id]['name'] ?? null;
    }

    public static function exists(string $id): bool
    {
        return isset(self::all()[$id]);
    }
}
