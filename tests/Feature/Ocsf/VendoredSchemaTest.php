<?php

declare(strict_types=1);

use App\Ocsf\EventValidator;
use App\Ocsf\Vendor;
use Illuminate\Support\Facades\File;

/** A tiny export in the schema server's format: one class with a profile attribute, a constraint, an array and an enum. */
function miniExport(string $caption = 'Probe'): string
{
    return json_encode([
        'version' => '1.10.0',
        'types' => ['string_t' => ['caption' => 'String'], 'integer_t' => ['caption' => 'Integer'], 'long_t' => ['caption' => 'Long'], 'timestamp_t' => ['type' => 'long_t'], 'port_t' => ['type' => 'integer_t', 'range' => [0, 65535]]],
        'objects' => ['endpoint' => ['name' => 'endpoint', 'attributes' => ['port' => ['type' => 'port_t', 'requirement' => 'optional'], 'ip' => ['type' => 'string_t', 'requirement' => 'required']]]],
        'base_event' => ['attributes' => ['class_uid' => ['type' => 'integer_t', 'requirement' => 'required'], 'time' => ['type' => 'timestamp_t', 'requirement' => 'required']]],
        'classes' => ['probe' => [
            'name' => 'probe', 'uid' => 9001, 'caption' => $caption, 'category' => 'x', 'category_name' => 'X',
            '@deprecated' => ['message' => 'Use <code>other</code>.', 'since' => '1.2.0', 'superseded_by' => ['other']],
            'constraints' => ['at_least_one' => ['src', 'dst']],
            'attributes' => [
                'class_uid' => ['type' => 'integer_t', 'requirement' => 'required'],
                'time' => ['type' => 'timestamp_t', 'requirement' => 'required'],
                'status_id' => ['type' => 'integer_t', 'requirement' => 'required', 'enum' => ['0' => [], '2' => [], '99' => []]],
                'cloud' => ['type' => 'object_t', 'object_type' => 'endpoint', 'requirement' => 'required', 'profile' => 'cloud'],
                'src' => ['type' => 'object_t', 'object_type' => 'endpoint', 'requirement' => 'optional'],
                'dst' => ['type' => 'object_t', 'object_type' => 'endpoint', 'requirement' => 'optional', 'is_array' => true],
            ],
        ]],
    ], JSON_THROW_ON_ERROR);
}

/** @return array{required: list<string>, properties: array<string, array<string, mixed>>, anyOf: list<array<string, mixed>>} */
function schema(string $file): array
{
    /** @var array{required: list<string>, properties: array<string, array<string, mixed>>, anyOf: list<array<string, mixed>>} $decoded */
    $decoded = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);

    return $decoded;
}

function scratchDirectory(): string
{
    $dir = storage_path('framework/testing/ocsf-'.bin2hex(random_bytes(4)));
    File::ensureDirectoryExists($dir);

    return $dir;
}

it('ships intact vendored schemas of the pinned version', function (): void {
    expect(Vendor::problems())->toBe([])
        ->and(Vendor::VERSION)->toBe('1.10.0')
        ->and(count(Vendor::classes()))->toBeGreaterThan(80)
        ->and(Vendor::class(3002)?->name)->toBe('authentication')
        ->and(Vendor::class(0)?->name)->toBe('base_event');
});

it('compiles every vendored class offline and finds its required attributes', function (): void {
    $validator = new EventValidator;

    foreach (Vendor::classes() as $uid => $class) {
        $report = $validator->validate(json_decode((string) json_encode(['class_uid' => $uid])));
        expect($report->class?->uid)->toBe($uid, "class {$class->name} did not resolve");
        foreach ($report->errors as $issue) {
            expect($issue->message)->toBeIn(['required', 'needs at least one of '.substr($issue->message, 22), 'needs exactly one of '.substr($issue->message, 21)], "{$class->name} {$issue->pointer}: {$issue->message}");
        }
    }
});

it('reports hand edits, missing files and unlisted files', function (): void {
    $dir = scratchDirectory();
    Vendor::write(miniExport(), $dir);
    expect(Vendor::problems($dir))->toBe([]);

    file_put_contents($dir.'/classes/probe.json', ' ', FILE_APPEND);
    unlink($dir.'/classes/base_event.json');
    file_put_contents($dir.'/objects/stray.json', '{}');

    expect(Vendor::problems($dir))->toHaveCount(3);
    File::deleteDirectory($dir);
});

it('writes the same files twice and removes ones the export no longer has', function (): void {
    $dir = scratchDirectory();
    Vendor::write(miniExport(), $dir);
    $first = (string) file_get_contents($dir.'/manifest.json');
    file_put_contents($dir.'/objects/stale.json', '{}');

    Vendor::write(miniExport(), $dir);

    expect(file_get_contents($dir.'/manifest.json'))->toBe($first)->and(file_exists($dir.'/objects/stale.json'))->toBeFalse();
    File::deleteDirectory($dir);
});

it('turns an export into schemas with `time` and profile attributes optional, enums, arrays and constraints', function (): void {
    $dir = scratchDirectory();
    Vendor::write(miniExport(), $dir);
    $probe = schema($dir.'/classes/probe.json');
    $classes = Vendor::classes($dir);

    expect($probe['required'])->toBe(['class_uid', 'status_id'])
        ->and($probe['properties']['status_id']['enum'])->toBe([0, 2, 99])
        ->and($probe['properties']['class_uid'])->toBe(['type' => 'integer', 'const' => 9001])
        ->and($probe['properties']['dst']['type'])->toBe('array')
        ->and($probe['anyOf'])->toBe([['required' => ['src']], ['required' => ['dst']]])
        ->and($classes[9001]->deprecated)->toBe(['message' => 'Use other.', 'since' => '1.2.0', 'superseded_by' => ['other']])
        ->and($classes[0]->name)->toBe('base_event')
        ->and(schema($dir.'/objects/endpoint.json')['properties']['port'])->toEqual(['type' => 'integer', 'minimum' => 0, 'maximum' => 65535]);
    File::deleteDirectory($dir);
});

it('refuses an export of another OCSF version', function (): void {
    expect(fn () => Vendor::write((string) json_encode(['version' => '1.9.0']), scratchDirectory()))->toThrow(InvalidArgumentException::class);
});
