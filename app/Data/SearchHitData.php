<?php

declare(strict_types=1);

namespace App\Data;

use App\Search\HitKind;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class SearchHitData extends Data
{
    /** @param string|null $title null for Restricted Evidence the viewer is not named on */
    public function __construct(public HitKind $kind, public string $code, public ?string $title, public string $path) {}
}
