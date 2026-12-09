<?php

declare(strict_types=1);

namespace App\OpenApi;

use Attribute;

/** Marks a Data array property as a list of cases of one enum for the OpenAPI document; pair it with `LiteralTypeScriptType` for the TypeScript. */
#[Attribute(Attribute::TARGET_PARAMETER | Attribute::TARGET_PROPERTY)]
final readonly class EnumList
{
    /** @param class-string<\BackedEnum> $enum */
    public function __construct(public string $enum) {}
}
