<?php

declare(strict_types=1);

namespace App\Data;

use App\Records\Pap;
use App\Records\Tlp;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One record of an Incident that carries its own TLP or PAP, with its effective markings. */
#[TypeScript]
final class MarkingRowData extends Data
{
    /**
     * @param  string  $type  plain name of the record type (Evidence, Finding, Event ...)
     * @param  string|null  $label  what the record says; null when the reader may not see it (Restricted Evidence)
     */
    public function __construct(
        public string $code,
        public string $type,
        public ?string $label,
        public Tlp $tlp,
        public Pap $pap,
        public bool $tlp_inherited,
        public bool $pap_inherited,
        public int $version,
    ) {}
}
