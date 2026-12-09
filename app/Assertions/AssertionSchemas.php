<?php

declare(strict_types=1);

namespace App\Assertions;

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\Validator;
use RuntimeException;
use stdClass;

/** The versioned JSON Schemas of Assertion `details`, read from `resources/schemas/assertions`. Stateless; one instance serves every request. */
final class AssertionSchemas
{
    /** @var array<string, stdClass> decoded schemas by path */
    private static array $documents = [];

    private readonly Validator $validator;

    public function __construct()
    {
        $this->validator = new Validator(null, 25, false);
    }

    public static function directory(): string
    {
        return resource_path('schemas/assertions');
    }

    /** @return list<int> every schema version the type has, ascending */
    public function versions(AssertionType $type): array
    {
        $versions = [];
        foreach (glob(self::directory().'/'.$type->value.'/*.json') ?: [] as $path) {
            $versions[] = (int) basename($path, '.json');
        }
        sort($versions);

        return $versions;
    }

    /** The version a new Assertion of this type is written against. */
    public function latest(AssertionType $type): int
    {
        $versions = $this->versions($type);

        return $versions === [] ? throw new RuntimeException("Assertion type {$type->value} has no schema.") : max($versions);
    }

    /**
     * The problems with `$details` (decoded with objects; null means none given) as JSON pointers relative to it; empty when valid.
     *
     * @return array<string, list<string>>
     */
    public function validate(AssertionType $type, int $version, mixed $details): array
    {
        if (! in_array($version, $this->versions($type), true)) {
            return ['' => ["Unknown schema version {$version} for {$type->value}."]];
        }
        $result = $this->validator->validate($details ?? new stdClass, $this->schema($type, $version));
        $error = $result->error();

        return $error === null ? [] : $this->collect($error);
    }

    private function schema(AssertionType $type, int $version): stdClass
    {
        $path = self::directory().'/'.$type->value.'/'.$version.'.json';
        if (! isset(self::$documents[$path])) {
            $decoded = json_decode((string) file_get_contents($path), false, 512, JSON_THROW_ON_ERROR);
            self::$documents[$path] = $decoded instanceof stdClass ? $decoded : throw new RuntimeException("{$path} is not a JSON Schema object.");
        }

        return self::$documents[$path];
    }

    /** @return array<string, list<string>> */
    private function collect(ValidationError $error): array
    {
        $found = [];
        foreach ($this->leaves($error) as [$path, $message]) {
            $pointer = $path === [] ? '' : '/'.implode('/', array_map(static fn (string $s): string => str_replace(['~', '/'], ['~0', '~1'], $s), $path));
            $found[$pointer][] = $message;
        }

        return $found;
    }

    /** @return list<array{list<string>, string}> */
    private function leaves(ValidationError $error): array
    {
        $path = array_values(array_map(strval(...), $error->data()->fullPath()));
        /** @var list<ValidationError> $sub */
        $sub = $error->subErrors();
        if ($sub !== []) {
            $found = [];
            foreach ($sub as $inner) {
                array_push($found, ...$this->leaves($inner));
            }

            return $found;
        }
        if ($error->keyword() === 'required') {
            $missing = $error->args()['missing'] ?? [];

            return array_map(static fn (mixed $name): array => [[...$path, is_scalar($name) ? (string) $name : '?'], 'required'], is_array($missing) ? array_values($missing) : [$missing]);
        }

        return [[$path, (new ErrorFormatter)->formatErrorMessage($error)]];
    }
}
