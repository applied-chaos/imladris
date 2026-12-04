<?php

declare(strict_types=1);

namespace App\Data;

use App\Observations\Merge\FieldState;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class MergeFieldData extends Data
{
    public function __construct(public string $field, public ?string $survivor, public ?string $absorbed, public FieldState $state) {}
}
