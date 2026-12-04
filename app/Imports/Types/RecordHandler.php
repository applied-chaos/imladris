<?php

declare(strict_types=1);

namespace App\Imports\Types;

use App\Citations\ClaimType;
use App\Citations\NewCitation;
use App\Findings\Support\NodeKind;
use App\Imports\Applied;
use App\Imports\ApplyContext;
use App\Imports\BundleRecord;
use App\Imports\RecordType;
use App\Records\Record;

/**
 * How one bundle record type is applied, read back and rolled back. A parser never sees this: it writes a bundle. A ticket
 * that adds a record type (Events) implements this class and replaces its entry in `RecordHandlers`; nothing else in the
 * Import pipeline changes.
 */
abstract class RecordHandler
{
    abstract public function type(): RecordType;

    /** @return class-string<Record> the table rows this type creates */
    abstract public function model(): string;

    /**
     * Matches the record by its natural key or creates it (with its Citations, Review State and markings through
     * `ApplyContext::settle()`), inside a savepoint the caller opens. Throws `RecordError` or a validation error to refuse it.
     */
    abstract public function apply(BundleRecord $record, ApplyContext $ctx): Applied;

    /**
     * One line per record id for the Records table.
     *
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    abstract public function describe(array $ids): array;

    /**
     * The order records of this type are applied in, when one may refer to another.
     *
     * @param  list<BundleRecord>  $records
     * @return list<BundleRecord>
     */
    public function order(array $records): array
    {
        return $records;
    }

    /** A second pass once every record of every type exists, for references that point forward (Finding Citations). */
    public function settleLinks(BundleRecord $record, ApplyContext $ctx): void {}

    /** The claim type whose Citations belong to records of this type and roll back with them. */
    public function claimType(): ?ClaimType
    {
        return null;
    }

    /** Where the record sits in the Support graph; null when Support does not apply and acceptance needs no check. */
    public function supportNode(): ?NodeKind
    {
        return null;
    }

    /**
     * Other rows that exist only for the record and go and come back with it.
     *
     * @return list<Record>
     */
    public function children(Record $record): array
    {
        return [];
    }

    /**
     * Observations that must be live before the record can be restored.
     *
     * @return list<string> Observation ids
     */
    public function needs(Record $record): array
    {
        return [];
    }

    /** @return list<NewCitation> */
    protected function citations(BundleRecord $record): array
    {
        return array_map(NewCitation::fromInput(...), $record->maps('citations'));
    }

    /**
     * Plain strings from a plucked column, keyed by id.
     *
     * @param  array<array-key, mixed>  $plucked
     * @return array<string, string>
     */
    protected function column(array $plucked): array
    {
        $out = [];
        foreach ($plucked as $id => $value) {
            $out[(string) $id] = is_string($value) ? $value : '';
        }

        return $out;
    }
}
