<?php

declare(strict_types=1);

namespace App\Http\Access;

use App\Models\Principal;
use Attribute;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

#[Attribute(Attribute::TARGET_METHOD)]
final readonly class RequiresAdmin implements AccessRequirement
{
    public function check(Request $request, Principal $principal): void
    {
        if (! $principal->is_admin || $principal->isAgent()) {
            throw new AccessDeniedHttpException('Requires an Admin');
        }
    }
}
