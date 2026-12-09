<?php

declare(strict_types=1);

namespace App\Data;

use App\Assertions\SubjectKind;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The subject or object of an Assertion, shown as the Entity a reference means today (after merge redirects). */
#[TypeScript]
final class AssertionEntityData extends Data
{
    public function __construct(public SubjectKind $kind, public string $id, public string $reference, public string $name) {}
}
