<?php

declare(strict_types=1);

namespace App\Imports\Types;

use App\Citations\ClaimType;
use App\Citations\NewCitation;
use App\Imports\Applied;
use App\Imports\ApplyContext;
use App\Imports\BundleRecord;
use App\Imports\MatchedCitations;
use App\Imports\Outcome;
use App\Imports\RecordType;
use App\Records\Record;
use LogicException;

/** How one bundle record type is applied, read back and rolled back; a parser never sees it, it writes a bundle. */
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

    /** The outcome for a record that already exists: it keeps its own fields and gains the bundle's new Citations. */
    protected function matched(Record $existing, string $code, BundleRecord $record, ApplyContext $ctx): Applied
    {
        $type = $this->claimType() ?? throw new LogicException("{$this->type()->value} has no Citations");
        $added = app(MatchedCitations::class)->add($ctx, $type, $existing, $this->citations($record));

        return new Applied($existing, $code, Outcome::Matched, [], $added);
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
