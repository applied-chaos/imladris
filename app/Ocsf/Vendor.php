<?php

declare(strict_types=1);

namespace App\Ocsf;

use InvalidArgumentException;
use RuntimeException;

/**
 * The vendored OCSF 1.10.0 schema files (ADR 0049): reading them, writing them from an export, and checking them for drift.
 * Only the `ocsf:vendor` command ever touches the network; validation reads these files and nothing else.
 */
final class Vendor
{
    public const string VERSION = '1.10.0';

    /** Every profile the schema server can export together (it cannot combine the linux and macos user profiles). */
    public const array PROFILES = ['trace', 'host', 'datetime', 'cloud', 'container', 'data_classification', 'load_balancer', 'osint', 'physical_site', 'network_proxy', 'record_integrity', 'security_control', 'incident', 'ai_operation'];

    /** @var array<string, array{classes: array<int, OcsfClass>, files: array<string, string>}> */
    private static array $manifests = [];

    public static function directory(): string
    {
        return resource_path('ocsf/'.self::VERSION);
    }

    public static function exportUrl(): string
    {
        return 'https://schema.ocsf.io/'.self::VERSION.'/export/schema?profiles='.implode(',', self::PROFILES);
    }

    /** @return array<int, OcsfClass> by class uid */
    public static function classes(?string $directory = null): array
    {
        return self::manifest($directory ?? self::directory())['classes'];
    }

    public static function class(int $uid): ?OcsfClass
    {
        return self::classes()[$uid] ?? null;
    }

    /** Writes the schema files for `$export`, replaces the old ones and records their hashes. Running it twice changes nothing. */
    public static function write(string $exportBody, string $directory): void
    {
        $export = json_decode($exportBody, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($export) || ($export['version'] ?? null) !== self::VERSION) {
            throw new InvalidArgumentException('The export is not OCSF '.self::VERSION.'.');
        }
        /** @var array<string, mixed> $export */
        $built = (new SchemaBuilder)->build($export);

        $hashes = [];
        foreach ($built['files'] as $path => $content) {
            $hashes[$path] = hash('sha256', $content);
            self::put($directory.'/'.$path, $content);
        }
        foreach (self::present($directory) as $path) {
            if (! isset($hashes[$path])) {
                unlink($directory.'/'.$path);
            }
        }

        $manifest = [
            'version' => self::VERSION,
            'source' => ['url' => self::exportUrl(), 'sha256' => hash('sha256', $exportBody)],
            'classes' => $built['classes'],
            'files' => $hashes,
        ];
        self::put($directory.'/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n");
        unset(self::$manifests[$directory]);
    }

    /** @return list<string> what is wrong with the vendored files: edited, missing or unlisted */
    public static function problems(?string $directory = null): array
    {
        $directory ??= self::directory();
        if (! is_file($directory.'/manifest.json')) {
            return ['manifest.json is missing: run `make ocsf`.'];
        }
        $listed = self::manifest($directory)['files'];
        $problems = [];
        foreach ($listed as $path => $hash) {
            $file = $directory.'/'.$path;
            if (! is_file($file)) {
                $problems[] = "{$path} is missing.";
            } elseif (hash_file('sha256', $file) !== $hash) {
                $problems[] = "{$path} was edited by hand; regenerate it with `make ocsf`.";
            }
        }
        foreach (self::present($directory) as $path) {
            if (! isset($listed[$path])) {
                $problems[] = "{$path} is not in manifest.json.";
            }
        }

        return $problems;
    }

    /** @return array{classes: array<int, OcsfClass>, files: array<string, string>} */
    private static function manifest(string $directory): array
    {
        if (isset(self::$manifests[$directory])) {
            return self::$manifests[$directory];
        }
        $raw = file_get_contents($directory.'/manifest.json');
        if ($raw === false) {
            throw new RuntimeException('The vendored OCSF manifest is missing: run `make ocsf`.');
        }
        /** @var array{classes: list<array{uid: int, name: string, caption: string, category: string, category_name: string, deprecated: array{message: string, since: string, superseded_by: list<string>}|null}>, files: array<string, string>} $manifest */
        $manifest = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        $classes = [];
        foreach ($manifest['classes'] as $class) {
            $classes[$class['uid']] = new OcsfClass($class['uid'], $class['name'], $class['caption'], $class['category'], $class['category_name'], $class['deprecated']);
        }

        return self::$manifests[$directory] = ['classes' => $classes, 'files' => $manifest['files']];
    }

    /** @return list<string> schema files under `classes/` and `objects/` */
    private static function present(string $directory): array
    {
        $found = [];
        foreach (['classes', 'objects'] as $kind) {
            foreach (glob("{$directory}/{$kind}/*.json") ?: [] as $file) {
                $found[] = $kind.'/'.basename($file);
            }
        }

        return $found;
    }

    private static function put(string $path, string $content): void
    {
        if (is_file($path) && file_get_contents($path) === $content) {
            return;
        }
        $dir = dirname($path);
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new RuntimeException("Cannot create {$dir}.");
        }
        file_put_contents($path, $content);
    }
}
