<?php

declare(strict_types=1);

namespace App\Http\Access;

use App\Models\Principal;
use App\ReferenceData\ReferenceAccess;
use Attribute;
use Illuminate\Http\Request;

#[Attribute(Attribute::TARGET_METHOD)]
final readonly class RequiresReferenceEditor implements AccessRequirement
{
    public function check(Request $request, Principal $principal): void
    {
        ReferenceAccess::requireEditor($principal);
    }
}
