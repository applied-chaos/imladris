<?php

declare(strict_types=1);

namespace App\Ocsf;

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\Validator;
use stdClass;

/**
 * Checks an OCSF event against the vendored 1.10.0 schema of its class, offline. The event must be decoded with objects
 * (`json_decode($text)`, not `true`) so an empty `{}` is not mistaken for an array. `time` is optional (ADR 0049); a present
 * `metadata.version` must be the pinned version. Stateless, so one instance serves every request.
 */
final class EventValidator
{
    private const int MAX_ERRORS = 25;

    /** @var array<string, array<string, mixed>> decoded schema files by path; the singleton keeps them for the worker's life */
    private array $documents = [];

    private readonly Validator $validator;

    public function __construct()
    {
        $this->validator = new Validator(null, self::MAX_ERRORS, false);
        $this->validator->resolver()?->registerPrefix('https://schema.ocsf.io/'.Vendor::VERSION.'/', Vendor::directory());
    }

    public function validate(mixed $event): EventReport
    {
        if (! $event instanceof stdClass) {
            return new EventReport(null, [new OcsfIssue('', 'must be a JSON object', 'base_event')], []);
        }
        $uid = $event->class_uid ?? null;
        if ($uid === null) {
            return new EventReport(null, [new OcsfIssue('/class_uid', 'required', 'base_event.class_uid')], []);
        }
        $class = is_int($uid) ? Vendor::class($uid) : null;
        if ($class === null) {
            return new EventReport(null, [new OcsfIssue('/class_uid', 'is not an OCSF '.Vendor::VERSION.' class uid; use `other` for a source nobody has mapped', 'base_event.class_uid')], []);
        }

        $errors = [];
        $result = $this->validator->validate($event, SchemaBuilder::id(Vendor::VERSION, 'classes', $class->name));
        if ($result->error() !== null) {
            foreach ($this->leaves($result->error()) as $issue) {
                $errors[$issue['path'] === [] ? '' : implode('/', $issue['path'])] ??= $this->issue($class, $issue['path'], $issue['keyword'] === 'enum' ? 'must be one of '.$this->allowed($class, $issue['path']) : $issue['message']);
            }
        }
        $metadata = $event->metadata ?? null;
        $version = $metadata instanceof stdClass ? ($metadata->version ?? null) : null;
        if ($version !== null && $version !== Vendor::VERSION) {
            $errors['metadata/version'] ??= new OcsfIssue('/metadata/version', 'must be '.Vendor::VERSION.', the OCSF version this server validates against', 'metadata.version');
        }

        $warnings = $class->deprecated === null ? [] : [new OcsfIssue('/class_uid', "class {$class->name} is deprecated since {$class->deprecated['since']}: {$class->deprecated['message']}", "{$class->name}.class_uid")];

        return new EventReport($class, array_values($errors), $warnings);
    }

    /** @return list<array{path: list<string>, message: string, keyword: string}> */
    private function leaves(ValidationError $error): array
    {
        $path = array_values(array_map(strval(...), $error->data()->fullPath()));
        /** @var list<ValidationError> $sub */
        $sub = $error->subErrors();
        $keyword = $error->keyword();

        if ($keyword === 'anyOf' || $keyword === 'oneOf') {
            $names = [];
            foreach ($sub as $branch) {
                /** @var list<ValidationError> $inner */
                $inner = $branch->subErrors();
                foreach ($inner === [] ? [$branch] : $inner as $leaf) {
                    array_push($names, ...self::names($leaf->args()['missing'] ?? []));
                }
            }

            return [['path' => $path, 'message' => ($keyword === 'anyOf' ? 'needs at least one of ' : 'needs exactly one of ').implode(', ', array_values(array_unique($names))), 'keyword' => $keyword]];
        }
        if ($sub !== []) {
            $found = [];
            foreach ($sub as $inner) {
                array_push($found, ...$this->leaves($inner));
            }

            return $found;
        }

        $args = $error->args();
        if ($keyword === 'required') {
            return array_map(static fn (string $name): array => ['path' => [...$path, $name], 'message' => 'required', 'keyword' => 'required'], self::names($args['missing'] ?? []));
        }
        $message = match ($keyword) {
            'type' => 'must be '.implode(' or ', self::names($args['expected'] ?? [])).', not '.$error->data()->type(),
            'enum' => '',
            'const' => 'must be '.implode('', self::names($args['expected'] ?? [])),
            'pattern' => 'does not have the format OCSF defines for this type',
            default => (new ErrorFormatter)->formatErrorMessage($error),
        };

        return [['path' => $path, 'message' => $message, 'keyword' => $keyword]];
    }

    /** @return list<string> scalars of a keyword argument, whether it holds one or a list */
    private static function names(mixed $value): array
    {
        $values = is_array($value) ? $value : [$value];

        return array_values(array_map(static fn (mixed $v): string => is_scalar($v) ? (string) $v : '?', $values));
    }

    /** @param list<string> $path */
    private function issue(OcsfClass $class, array $path, string $message): OcsfIssue
    {
        $pointer = $path === [] ? '' : '/'.implode('/', array_map(static fn (string $s): string => str_replace(['~', '/'], ['~0', '~1'], $s), $path));

        return new OcsfIssue($pointer, $message, $this->attribute($class, $path));
    }

    /** @param list<string> $path */
    private function allowed(OcsfClass $class, array $path): string
    {
        [, $node, $attribute] = $this->locate($class, $path);
        $property = self::properties($node)[$attribute] ?? [];
        $property = is_array($property) && is_array($property['items'] ?? null) ? $property['items'] : $property;
        $values = is_array($property) && is_array($property['enum'] ?? null) ? $property['enum'] : [];
        sort($values);

        return implode(', ', array_map(static fn (mixed $v): string => is_scalar($v) ? (string) $v : '?', array_slice($values, 0, 15))).(count($values) > 15 ? ', ...' : '');
    }

    /**
     * `object.attribute` for the place `$path` names: the object (or class) that declares the last attribute.
     *
     * @param  list<string>  $path
     */
    private function attribute(OcsfClass $class, array $path): string
    {
        [$owner, , $attribute] = $this->locate($class, $path);

        return $owner === '' ? $attribute : "{$owner}.{$attribute}";
    }

    /**
     * Follows `$path` through the class schema: the declaring object's name, its schema and the last attribute name.
     *
     * @param  list<string>  $path
     * @return array{string, array<string, mixed>, string}
     */
    private function locate(OcsfClass $class, array $path): array
    {
        $names = array_values(array_filter($path, static fn (string $segment): bool => ! ctype_digit($segment)));
        $owner = $class->name;
        $node = $this->document('classes/'.SchemaBuilder::file($class->name));
        foreach (array_slice($names, 0, -1) as $segment) {
            $property = self::properties($node)[$segment] ?? null;
            $property = is_array($property) && is_array($property['items'] ?? null) ? $property['items'] : $property;
            $ref = is_array($property) ? ($property['$ref'] ?? null) : null;
            if (! is_string($ref)) {
                return ['', [], implode('.', $names)];
            }
            $owner = substr(basename($ref), 0, -5);
            $node = $this->document('objects/'.basename($ref));
        }

        return [$owner, $node, $names === [] ? $class->name : end($names)];
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private static function properties(array $node): array
    {
        /** @var array<string, mixed> $properties */
        $properties = is_array($node['properties'] ?? null) ? $node['properties'] : [];

        return $properties;
    }

    /** @return array<string, mixed> */
    private function document(string $path): array
    {
        if (! isset($this->documents[$path])) {
            $raw = file_get_contents(Vendor::directory().'/'.$path);
            /** @var array<string, mixed> $decoded */
            $decoded = $raw === false ? [] : json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            $this->documents[$path] = $decoded;
        }

        return $this->documents[$path];
    }
}
