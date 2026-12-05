<?php

declare(strict_types=1);

namespace App\Imports;

use App\Models\Principal;
use App\Nvd\NvdVulnerabilities;
use Illuminate\Validation\ValidationException;

/**
 * Makes the Vulnerability items a bundle names before its transaction opens (ADR 0035), so the lookup against NVD
 * never runs inside it. Exposures, Reference Links and Courses of Action are the records that name a CVE.
 */
final class NvdPrepass
{
    public function __construct(private readonly BundleReader $reader, private readonly NvdVulnerabilities $nvd) {}

    /** @throws InvalidBundle */
    public function runRaw(string $raw, ?string $contentType, Principal $author): void
    {
        $this->run($this->reader->read($raw, $contentType), $author);
    }

    /** @throws InvalidBundle */
    public function run(Bundle $bundle, Principal $author): void
    {
        $named = [];
        foreach ($bundle->records as $record) {
            foreach ($this->cves($record) as $cve) {
                $named[strtoupper($cve)] ??= $record->id();
            }
        }
        if ($named === []) {
            return;
        }
        try {
            $this->nvd->ensure(array_map(strval(...), array_keys($named)), $author);
        } catch (ValidationException $e) {
            $problems = [];
            $ids = array_values($named);
            foreach ($e->errors() as $key => $messages) {
                $index = (int) substr($key, strlen('cves.'));
                foreach ((array) $messages as $message) {
                    $problems[] = 'record '.($ids[$index] ?? '?').': '.(is_string($message) ? $message : '');
                }
            }
            throw new InvalidBundle($problems === [] ? ['A CVE could not be imported'] : $problems);
        }
    }

    /** @return list<string> */
    private function cves(BundleRecord $record): array
    {
        $found = match ($record->type()) {
            RecordType::Observation->value => [$record->map('data')['vulnerability'] ?? null],
            RecordType::ReferenceLink->value => [$record->string('reference')],
            RecordType::CourseOfAction->value => array_map(static fn (array $t): mixed => $t['code'] ?? null, $record->maps('targets')),
            default => [],
        };

        return array_values(array_filter($found, static fn (mixed $v): bool => is_string($v) && NvdVulnerabilities::isCve($v)));
    }
}
