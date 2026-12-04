<?php

declare(strict_types=1);

namespace App\Data;

use App\Imports\RecordType;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ImportWarningData extends Data
{
    public function __construct(public string $message, public int $count, public RecordType $type) {}
}
