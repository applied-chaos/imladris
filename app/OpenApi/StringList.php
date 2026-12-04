<?php

declare(strict_types=1);

namespace App\OpenApi;

use Attribute;

/** Marks a Data array property as a list of strings for the OpenAPI document. */
#[Attribute(Attribute::TARGET_PARAMETER | Attribute::TARGET_PROPERTY)]
final class StringList {}
