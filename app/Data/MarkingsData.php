<?php

declare(strict_types=1);

namespace App\Data;

use App\Records\Pap;
use App\Records\Tlp;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The effective markings of one record (its own override, else the Incident default). */
#[TypeScript]
final class MarkingsData extends Data
{
    public function __construct(public string $code, public Tlp $tlp, public Pap $pap, public int $version) {}
}
