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
    /**
     * @param  bool  $tlp_inherited  true while the record has no TLP of its own and follows the Incident default
     * @param  bool  $pap_inherited  true while the record has no PAP of its own and follows the Incident default
     */
    public function __construct(public string $code, public Tlp $tlp, public Pap $pap, public int $version, public bool $tlp_inherited, public bool $pap_inherited) {}
}
