<?php

declare(strict_types=1);

namespace Tests\Support;

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;
use stdClass;

/** Validates a STIX 2.1 bundle against the OASIS JSON schemas vendored in tests/Fixtures/stix2-schemas. */
final class StixSchema
{
    private const string BASE = 'http://raw.githubusercontent.com/oasis-open/cti-stix2-json-schemas/stix2.1/schemas/';

    private const string UUID = '[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}';

    private const array SDO = ['attack-pattern', 'campaign', 'course-of-action', 'grouping', 'identity', 'incident', 'indicator', 'infrastructure', 'intrusion-set', 'location', 'malware', 'malware-analysis', 'note', 'observed-data', 'opinion', 'report', 'threat-actor', 'tool', 'vulnerability'];

    private const array SRO = ['relationship', 'sighting'];

    private const array SCO = ['artifact', 'autonomous-system', 'directory', 'domain-name', 'email-addr', 'email-message', 'file', 'ipv4-addr', 'ipv6-addr', 'mac-addr', 'mutex', 'network-traffic', 'process', 'software', 'url', 'user-account', 'windows-registry-key', 'x509-certificate'];

    /** @return list<string> every schema violation, empty when the bundle is valid */
    public static function violations(string $json): array
    {
        $validator = new Validator(max_errors: 10, stop_at_first_error: false);
        $validator->resolver()?->registerPrefix(self::BASE, dirname(__DIR__).'/Fixtures/stix2-schemas');
        $formatter = new ErrorFormatter;
        $decoded = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        $asArray = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        // bundle.json lists only some object types and so cannot judge a real bundle; the shell is checked here, each object against its own schema below.
        if (! $decoded instanceof stdClass || ! is_array($asArray) || ($asArray['type'] ?? null) !== 'bundle'
            || ! is_string($asArray['id'] ?? null) || preg_match('/^bundle--'.self::UUID.'$/', $asArray['id']) !== 1
            || ! is_array($decoded->objects ?? null) || $decoded->objects === []) {
            return ['bundle: needs type, a bundle id and a non-empty objects array'];
        }
        $objects = $decoded->objects;
        $rows = $asArray['objects'];
        assert(is_array($rows));
        $ids = [];
        foreach ($rows as $row) {
            assert(is_array($row) && is_string($row['id']));
            $ids[$row['id']] = true;
        }

        $out = [];
        foreach ($rows as $i => $row) {
            assert(is_string($row['type']));
            $type = $row['type'];
            $label = "{$type} {$row['id']}";
            $schema = match (true) {
                in_array($type, self::SDO, true) => "sdos/{$type}.json",
                in_array($type, self::SRO, true) => "sros/{$type}.json",
                in_array($type, self::SCO, true) => "observables/{$type}.json",
                $type === 'extension-definition' => 'common/extension-definition.json',
                $type === 'marking-definition' => 'common/marking-definition.json',
                isset($row['created']) => 'common/core.json',
                default => 'common/cyber-observable-core.json',
            };
            $result = $validator->validate($objects[$i], self::BASE.$schema);
            if (! $result->isValid()) {
                $error = $result->error();
                array_push($out, ...self::flatten($label, $error === null ? [] : $formatter->format($error, false)));
            }
            if (preg_match('/^'.preg_quote($type, '/').'--'.self::UUID.'$/', $row['id']) !== 1) {
                $out[] = "{$label}: id does not match its type";
            }
            foreach (self::refs($row) as $path => $ref) {
                if (! isset($ids[$ref]) && ! str_starts_with($ref, 'marking-definition--')) {
                    $out[] = "{$label}: {$path} points at {$ref}, which is not in the bundle";
                }
            }
        }

        return $out;
    }

    /**
     * @param  array<array-key, mixed>  $errors
     * @return list<string>
     */
    private static function flatten(string $label, array $errors): array
    {
        $out = [];
        array_walk_recursive($errors, static function (mixed $message, mixed $path) use (&$out, $label): void {
            $out[] = $label.': '.(is_scalar($path) ? $path : '').' '.(is_scalar($message) ? $message : '');
        });

        return $out === [] ? ["{$label}: invalid"] : $out;
    }

    /**
     * @param  array<array-key, mixed>  $object
     * @return array<string, string> property path to the id it holds, for every `*_ref` and `*_refs`
     */
    private static function refs(array $object): array
    {
        $out = [];
        foreach ($object as $key => $value) {
            $key = (string) $key;
            if (str_ends_with($key, '_ref') && is_string($value)) {
                $out[$key] = $value;
            }
            if (str_ends_with($key, '_refs') && is_array($value) && $key !== 'object_marking_refs') {
                foreach ($value as $i => $ref) {
                    if (is_string($ref)) {
                        $out["{$key}[{$i}]"] = $ref;
                    }
                }
            }
        }

        return $out;
    }
}
