<?php

declare(strict_types=1);

namespace App\Observations\Kinds;

use App\Observations\Kind;
use App\Observations\Observation;
use App\Observations\ObservationReference;
use Illuminate\Validation\ValidationException;

final class ProcessKind extends KindDefinition
{
    private const string CODE = '/^[A-Z]{2}-\d+$/';

    public function rules(): array
    {
        return [
            'host' => ['required', 'string', 'regex:'.self::CODE],
            'image' => ['nullable', 'string', 'regex:'.self::CODE],
            'user' => ['nullable', 'string', 'regex:'.self::CODE],
            'parent' => ['nullable', 'string', 'regex:'.self::CODE],
            'pid' => ['nullable', 'integer', 'min:0'],
            'process_guid' => ['nullable', 'string', 'max:200'],
            'created_time' => ['nullable', 'date', 'regex:'.self::OFFSET],
            'command_line' => ['nullable', 'string', 'max:5000'],
            'cwd' => ['nullable', 'string', 'max:2000'],
            'integrity_level' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function references(): array
    {
        return [
            'host' => ReferenceField::to(Kind::Host),
            'image' => ReferenceField::to(Kind::File),
            'user' => ReferenceField::to(Kind::UserAccount),
            'parent' => ReferenceField::to(Kind::Process),
        ];
    }

    public function normalise(array $valid): array
    {
        return [
            'pid' => self::optionalInt($valid['pid'] ?? null),
            'process_guid' => self::optionalText($valid['process_guid'] ?? null),
            'created_time' => self::instant($valid['created_time'] ?? null),
            'command_line' => self::optionalText($valid['command_line'] ?? null),
            'cwd' => self::optionalText($valid['cwd'] ?? null),
            'integrity_level' => self::optionalText($valid['integrity_level'] ?? null),
        ];
    }

    public function check(array $details, array $refs): void
    {
        if (self::optionalText($details['process_guid'] ?? null) === null && self::optionalText($details['created_time'] ?? null) === null) {
            throw ValidationException::withMessages(['created_time' => ['A process needs a process_guid or a created_time to tell it from a reused pid.']]);
        }
    }

    public function checkRelated(array $details, array $related, ?string $selfId): void
    {
        $host = $related['host'] ?? null;
        $hostId = $host instanceof Observation ? $host->id : null;
        foreach (['image' => 'file', 'parent' => 'process'] as $field => $what) {
            $other = $related[$field] ?? null;
            if ($other instanceof Observation && $other->host_id !== $hostId) {
                throw ValidationException::withMessages([$field => ["The {$what} {$other->code} is not on the same Host as the process."]]);
            }
        }

        $parent = $related['parent'] ?? null;
        if (! $parent instanceof Observation || $selfId === null) {
            return;
        }
        $seen = [];
        for ($current = $parent->id; $current !== null && ! isset($seen[$current]); $current = $this->parentOf($current)) {
            if ($current === $selfId) {
                throw ValidationException::withMessages(['parent' => ["{$parent->code} is this process or one of its descendants."]]);
            }
            $seen[$current] = true;
        }
    }

    public function key(array $details, ?string $hostId, ?string $targetId): string
    {
        return $this->keyWith($details, $hostId, $targetId, []);
    }

    public function keyWith(array $details, ?string $hostId, ?string $targetId, array $references): string
    {
        $guid = self::optionalText($details['process_guid'] ?? null);
        if ($guid !== null) {
            return "{$hostId}|guid|".mb_strtolower($guid);
        }
        $created = self::text($details['created_time'] ?? null);
        $pid = $details['pid'] ?? null;
        if (is_int($pid)) {
            return "{$hostId}|pid|{$pid}|{$created}";
        }
        $image = $references['image'] ?? null;

        return "{$hostId}|image|".(is_string($image) ? $image : '-').'|'.hash('sha256', self::text($details['command_line'] ?? null))."|{$created}";
    }

    public function display(array $details, ?string $hostCode, ?string $targetCode): string
    {
        return $this->displayWith($details, $hostCode, $targetCode, []);
    }

    public function displayWith(array $details, ?string $hostCode, ?string $targetCode, array $references): string
    {
        $image = $references['image'] ?? null;
        $name = self::program(self::text($details['command_line'] ?? null))
            ?? (is_string($image) ? $image : null)
            ?? self::optionalText($details['process_guid'] ?? null)
            ?? 'process';
        $pid = $details['pid'] ?? null;

        return is_int($pid) ? "{$name} ({$pid})" : $name;
    }

    private function parentOf(string $id): ?string
    {
        $parent = ObservationReference::query()->where('observation_id', $id)->where('field', 'parent')->value('referenced_id');

        return is_string($parent) ? $parent : null;
    }

    private static function program(string $commandLine): ?string
    {
        $line = ltrim($commandLine);
        $first = preg_match('/^"([^"]*)"/', $line, $m) === 1 ? $m[1] : (preg_split('/\s+/', $line)[0] ?? '');
        $name = basename(str_replace('\\', '/', $first));

        return $name === '' ? null : $name;
    }
}
