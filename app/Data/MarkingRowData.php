<?php

declare(strict_types=1);

namespace App\Data;

use App\Records\MarkedType;
use App\Records\Pap;
use App\Records\Tlp;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One record of an Incident that carries its own TLP or PAP, with its effective markings. */
#[TypeScript]
final class MarkingRowData extends Data
{
    /**
     * @param  string  $type_label  plain name of the record type (Evidence, Clock Skew ...)
     * @param  string|null  $label  what the record says; null when the reader may not see it (Restricted Evidence)
     */
    public function __construct(
        public string $code,
        public MarkedType $type,
        public string $type_label,
        public ?string $label,
        public Tlp $tlp,
        public Pap $pap,
        public bool $tlp_inherited,
        public bool $pap_inherited,
        public int $version,
    ) {}
}
