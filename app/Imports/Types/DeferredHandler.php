<?php

declare(strict_types=1);

namespace App\Imports\Types;

use App\Imports\Applied;
use App\Imports\ApplyContext;
use App\Imports\BundleRecord;
use App\Imports\RecordError;
use App\Imports\RecordType;
use App\Records\Record;
use LogicException;

/** The seam for record types whose tickets have not landed: the schema accepts them, applying one refuses the bundle with a clear problem. The real handler replaces this entry in `RecordHandlers`. */
final class DeferredHandler extends RecordHandler
{
    public function __construct(private readonly RecordType $type) {}

    public function type(): RecordType
    {
        return $this->type;
    }

    public function model(): string
    {
        throw new LogicException("{$this->type->value} records are never created by this build.");
    }

    public function apply(BundleRecord $record, ApplyContext $ctx): Applied
    {
        throw new RecordError("{$this->type->value} records cannot be imported by this server yet");
    }

    public function describe(array $ids): array
    {
        return [];
    }
}
