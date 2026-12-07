<?php

declare(strict_types=1);

namespace App\Imports;

use App\Records\Json;
use JsonException;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;

/** Parses JSON or NDJSON and validates it against the published schema, each record against the definition its `type` names. */
final class BundleReader
{
    public const string CURRENT = '2.2';

    /** Event fields of ADR 0040, read from bundle version 2.2. */
    public const array EVENT_FIELDS_2_2 = ['actor_side', 'basis', 'confidence', 'sources', 'targets'];

    private const string SCHEMA_ID = 'urn:imladris:import-bundle';

    private readonly Validator $validator;

    public function __construct()
    {
        $this->validator = new Validator(max_errors: 25, stop_at_first_error: false);
        $this->validator->resolver()?->registerRaw(self::schemaText());
    }

    public static function schemaText(): string
    {
        $text = file_get_contents(resource_path('schemas/import-bundle.schema.json'));
        assert(is_string($text));

        return $text;
    }

    /** @throws InvalidBundle */
    public function read(string $raw, ?string $contentType): Bundle
    {
        if (! mb_check_encoding($raw, 'UTF-8')) {
            throw new InvalidBundle(['The bundle is not UTF-8 text']);
        }
        $ndjson = $contentType !== null && stripos($contentType, 'ndjson') !== false;
        [$header, $records, $lines] = $ndjson ? $this->splitLines($raw) : $this->splitJson($raw);

        $problems = $this->check([...$header, 'records' => []], 'bundle', self::SCHEMA_ID);
        $version = is_string($header['bundle_version'] ?? null) ? $header['bundle_version'] : '';
        $source = is_string($header['source'] ?? null) ? trim($header['source']) : '';
        if ($problems === [] && $records === []) {
            $problems[] = 'The bundle has no records';
        }
        $ids = [];
        foreach ($records as $index => $record) {
            if (! is_array($record)) {
                $problems[] = 'record #'.($index + 1).': must be an object';

                continue;
            }
            $where = $this->where($record, $index, $lines);
            $type = $record['type'] ?? null;
            $kind = is_string($type) ? RecordType::tryFrom($type) : null;
            if ($kind === null) {
                $problems[] = "{$where}: type must be one of ".implode(', ', array_map(static fn (RecordType $t): string => $t->value, RecordType::cases()));

                continue;
            }
            $found = $this->check($record, $where, self::SCHEMA_ID.'#/$defs/'.$this->definition($kind));
            array_push($problems, ...$found);
            if ($found === [] && ! $this->v2($version) && (array_key_exists('tlp', $record) || array_key_exists('pap', $record))) {
                $problems[] = "{$where}: tlp and pap need bundle_version 2.0 or later";
            }
            if ($found === []) {
                $later = [...($kind === RecordType::Event ? ['title' => '2.1'] : []), 'tags' => '2.1', 'category' => '2.1',
                    ...($kind === RecordType::Event ? array_fill_keys(self::EVENT_FIELDS_2_2, '2.2') : [])];
                foreach ($later as $field => $needs) {
                    if (array_key_exists($field, $record) && ! self::atLeast($version, $needs)) {
                        $problems[] = "{$where}: {$field}: needs bundle_version {$needs}";
                    }
                }
            }
            $id = is_string($record['id'] ?? null) ? $record['id'] : '';
            if ($id !== '') {
                if (preg_match('/^[A-Z]{2,3}-\d+$/', $id) === 1) {
                    $problems[] = "{$where}: a bundle id must not look like a record code such as HO-001";
                }
                if (isset($ids[$id])) {
                    $problems[] = "{$where}: the id is used more than once";
                }
                $ids[$id] = true;
            }
        }
        if ($problems !== []) {
            throw new InvalidBundle($problems);
        }

        $parser = $header['parser'] ?? null;

        return new Bundle($version, $source, is_array($parser) ? Parser::fromHeader($parser) : null, $this->wrap($records), $lines);
    }

    /**
     * @param  list<mixed>  $records
     * @return list<BundleRecord>
     */
    private function wrap(array $records): array
    {
        $out = [];
        foreach ($records as $record) {
            $object = Json::object($record);
            if ($object !== null) {
                $out[] = new BundleRecord($object);
            }
        }

        return $out;
    }

    private function v2(string $version): bool
    {
        return self::atLeast($version, '2.0');
    }

    public static function atLeast(string $version, string $wanted): bool
    {
        return $version !== '' && version_compare($version, $wanted, '>=');
    }

    private function definition(RecordType $type): string
    {
        return match ($type) {
            RecordType::ClockSkew => 'ClockSkewRecord',
            RecordType::ReferenceLink => 'ReferenceLinkRecord',
            RecordType::CourseOfAction => 'CourseOfActionRecord',
            default => ucfirst($type->value).'Record',
        };
    }

    /**
     * @param  array<mixed>  $record
     * @param  list<int>  $lines
     */
    private function where(array $record, int $index, array $lines): string
    {
        $id = is_string($record['id'] ?? null) && $record['id'] !== '' ? "record {$record['id']}" : 'record #'.($index + 1);

        return isset($lines[$index]) ? "line {$lines[$index]}, {$id}" : $id;
    }

    /**
     * @param  array<mixed>  $data
     * @return list<string>
     */
    private function check(array $data, string $where, string $schema): array
    {
        $object = json_decode(json_encode($data, JSON_THROW_ON_ERROR));
        $result = $this->validator->validate($object, $schema);
        $error = $result->error();
        if ($error === null) {
            return [];
        }
        $problems = [];
        /** @var array<string, list<string>> $keyed */
        $keyed = (new ErrorFormatter)->formatKeyed($error);
        foreach ($keyed as $path => $messages) {
            $field = trim(str_replace('/', '.', $path), '.');
            foreach ($messages as $message) {
                $problems[] = "{$where}: ".($field === '' ? '' : "{$field}: ").$message;
            }
        }

        return $problems;
    }

    /** @return array{0: array<string, mixed>, 1: list<mixed>, 2: list<int>} */
    private function splitJson(string $raw): array
    {
        try {
            $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidBundle(['Not valid JSON: '.$e->getMessage()]);
        }
        $data = Json::object($data);
        if ($data === null || $data === []) {
            throw new InvalidBundle(['The bundle must be a JSON object']);
        }
        $records = $data['records'] ?? [];
        unset($data['records']);
        if (! is_array($records) || ! array_is_list($records)) {
            throw new InvalidBundle(['bundle: records: must be an array']);
        }

        return [$data, $records, []];
    }

    /** @return array{0: array<string, mixed>, 1: list<mixed>, 2: list<int>} */
    private function splitLines(string $raw): array
    {
        $parsed = [];
        $lines = [];
        foreach (preg_split('/\R/', $raw) ?: [] as $n => $line) {
            if (trim($line) === '') {
                continue;
            }
            try {
                $parsed[] = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException $e) {
                throw new InvalidBundle(['line '.($n + 1).': not valid JSON: '.$e->getMessage()]);
            }
            $lines[] = $n + 1;
        }
        if ($parsed === []) {
            throw new InvalidBundle(['The bundle is empty']);
        }
        $header = Json::object(array_shift($parsed));
        array_shift($lines);
        if ($header === null || $header === []) {
            throw new InvalidBundle(['line 1: the header must be a JSON object']);
        }

        return [$header, $parsed, $lines];
    }
}
