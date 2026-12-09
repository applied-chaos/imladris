<?php

declare(strict_types=1);

namespace App\Ocsf;

use InvalidArgumentException;
use stdClass;

/**
 * Turns the OCSF schema server's `export/schema` document into one JSON Schema (draft 2020-12) file per class and per object.
 * Pure: no network, no clock, so the same export always yields the same bytes. Only what a validator needs is kept (types,
 * enums, ranges, patterns, required attributes, constraints); captions and prose are dropped. Two deliberate differences from
 * OCSF: `time` is never required (ADR 0049), attributes a profile adds are never required (an event opts into a profile with `metadata.profiles`, which this server does not track), and unknown attributes are allowed (the export cannot include both the linux and
 * macos user profiles, so a strict reading would refuse attributes that 1.10.0 does define).
 */
final class SchemaBuilder
{
    private const string DRAFT = 'https://json-schema.org/draft/2020-12/schema';

    private const array BASE_TYPES = ['boolean_t' => 'boolean', 'float_t' => 'number', 'integer_t' => 'integer', 'long_t' => 'integer', 'string_t' => 'string'];

    /** @var array<string, array<string, mixed>> */
    private array $types = [];

    /**
     * @param  array<string, mixed>  $export
     * @return array{files: array<string, string>, classes: list<array{name: string, uid: int, caption: string, category: string, category_name: string, deprecated: array{message: string, since: string, superseded_by: list<string>}|null}>}
     */
    public function build(array $export): array
    {
        $this->types = self::map($export, 'types');
        $files = [];
        $classes = [];

        foreach (self::map($export, 'objects') as $name => $object) {
            $files['objects/'.self::file($name)] = self::encode($this->schema('objects', $name, $object, null));
        }

        $all = self::map($export, 'classes');
        $all['base_event'] = self::map($export, 'base_event') + ['name' => 'base_event', 'uid' => 0, 'caption' => 'Base Event', 'category' => 'base', 'category_name' => 'Base'];
        ksort($all);
        foreach ($all as $name => $class) {
            $uid = $class['uid'] ?? null;
            if (! is_int($uid)) {
                throw new InvalidArgumentException("Class {$name} has no uid.");
            }
            $files['classes/'.self::file($name)] = self::encode($this->schema('classes', $name, $class, $uid));
            $classes[] = [
                'name' => $name,
                'uid' => $uid,
                'caption' => self::string($class['caption'] ?? $name),
                'category' => self::string($class['category'] ?? ''),
                'category_name' => self::string($class['category_name'] ?? ''),
                'deprecated' => self::deprecation($class['@deprecated'] ?? null),
            ];
        }
        ksort($files);

        return ['files' => $files, 'classes' => $classes];
    }

    /** The file name for a class or object (extensions use `win/reg_key`). */
    public static function file(string $name): string
    {
        return str_replace('/', '.', $name).'.json';
    }

    public static function id(string $version, string $kind, string $name): string
    {
        return "https://schema.ocsf.io/{$version}/{$kind}/".self::file($name);
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    private function schema(string $kind, string $name, array $definition, ?int $classUid): array
    {
        $properties = [];
        $required = [];
        foreach (self::map($definition, 'attributes') as $attribute => $spec) {
            $properties[$attribute] = $this->property($attribute, $spec, $classUid);
            if (($spec['requirement'] ?? null) === 'required' && ($spec['profile'] ?? null) === null && ! ($kind === 'classes' && $attribute === 'time')) {
                $required[] = $attribute;
            }
        }
        ksort($properties);
        sort($required);

        $schema = [
            '$schema' => self::DRAFT,
            '$id' => self::id(Vendor::VERSION, $kind, $name),
            'type' => 'object',
            'properties' => (object) $properties,
        ];
        if ($required !== []) {
            $schema['required'] = $required;
        }
        $constraints = self::map($definition, 'constraints');
        foreach (['at_least_one' => 'anyOf', 'just_one' => 'oneOf'] as $constraint => $keyword) {
            $names = $constraints[$constraint] ?? null;
            if (is_array($names) && $names !== []) {
                $schema[$keyword] = array_map(static fn (mixed $attribute): array => ['required' => [self::string($attribute)]], array_values($names));
            }
        }

        return $schema;
    }

    /**
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>|stdClass
     */
    private function property(string $attribute, array $spec, ?int $classUid): array|stdClass
    {
        $type = self::string($spec['type'] ?? 'string_t');
        if ($type === 'object_t') {
            $item = ['$ref' => self::id(Vendor::VERSION, 'objects', self::string($spec['object_type'] ?? ''))];
        } else {
            $item = $this->scalar($type, $spec);
        }
        if (is_array($spec['enum'] ?? null) && $spec['enum'] !== []) {
            $integer = ($item['type'] ?? null) === 'integer';
            $item['enum'] = array_map(static fn (int|string $key): int|string => $integer ? (int) $key : (string) $key, array_keys($spec['enum']));
        }
        if ($classUid !== null && $attribute === 'class_uid') {
            $item = ['type' => 'integer', 'const' => $classUid];
        }

        // A type with no JSON type (json_t) accepts anything: `{}`, never `[]`, which is not a schema.
        $item = $item === [] ? new stdClass : $item;

        return ($spec['is_array'] ?? false) === true ? ['type' => 'array', 'items' => $item] : $item;
    }

    /**
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>
     */
    private function scalar(string $type, array $spec): array
    {
        $schema = [];
        $seen = [];
        for ($current = $type; ! isset($seen[$current]); $current = self::string($this->types[$current]['type'] ?? '')) {
            $seen[$current] = true;
            $definition = $this->types[$current] ?? [];
            if (isset(self::BASE_TYPES[$current])) {
                $schema += ['type' => self::BASE_TYPES[$current]];
            }
            if (is_string($definition['regex'] ?? null) && ! isset($schema['pattern'])) {
                $schema['pattern'] = $definition['regex'];
            }
            if (is_array($definition['range'] ?? null) && count($definition['range']) === 2 && ! isset($schema['minimum'])) {
                [$schema['minimum'], $schema['maximum']] = array_values($definition['range']);
            }
            if (is_int($definition['max_len'] ?? null) && ! isset($schema['maxLength'])) {
                $schema['maxLength'] = $definition['max_len'];
            }
            if (! isset($definition['type'])) {
                break;
            }
        }
        if (is_int($spec['max_len'] ?? null)) {
            $schema['maxLength'] = $spec['max_len'];
        }

        return $schema;
    }

    /** @return array{message: string, since: string, superseded_by: list<string>}|null */
    private static function deprecation(mixed $value): ?array
    {
        if (! is_array($value)) {
            return null;
        }
        $superseded = $value['superseded_by'] ?? [];

        return [
            'message' => trim(strip_tags(self::string($value['message'] ?? ''))),
            'since' => self::string($value['since'] ?? ''),
            'superseded_by' => is_array($superseded) ? array_values(array_map(self::string(...), $superseded)) : [],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, array<string, mixed>>
     */
    private static function map(array $data, string $key): array
    {
        $value = $data[$key] ?? [];
        if (! is_array($value)) {
            throw new InvalidArgumentException("The OCSF export has no `{$key}` map.");
        }

        /** @var array<string, array<string, mixed>> $value */
        return $value;
    }

    private static function string(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /** @param array<string, mixed> $schema */
    private static function encode(array $schema): string
    {
        return json_encode($schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
    }
}
