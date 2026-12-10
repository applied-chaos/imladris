<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Props of the Evidence Item page. */
#[TypeScript]
final class EvidenceDetailData extends Data
{
    public function __construct(public IncidentData $incident, public EvidenceItemData $item) {}
}
