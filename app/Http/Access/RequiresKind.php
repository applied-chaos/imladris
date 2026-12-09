<?php

declare(strict_types=1);

namespace App\Http\Access;

use App\Models\Principal;
use App\Models\PrincipalKind;
use Attribute;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

#[Attribute(Attribute::TARGET_METHOD)]
final readonly class RequiresKind implements AccessRequirement
{
    public function __construct(public PrincipalKind $kind) {}

    public function check(Request $request, Principal $principal): void
    {
        if ($principal->kind !== $this->kind) {
            throw new AccessDeniedHttpException("Only {$this->kind->value} Principals may do this");
        }
    }
}
