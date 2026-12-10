<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A registered Evidence Item and the plan for uploading its bytes straight to the object store. */
#[TypeScript]
final class EvidenceUploadData extends Data
{
    public function __construct(public EvidenceItemData $item, public UploadPlanData $upload) {}
}
