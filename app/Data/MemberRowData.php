<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A member and, for Leads only, the codes of the Restricted Evidence that names them. */
#[TypeScript]
final class MemberRowData extends Data
{
    /** @param list<string> $restricted */
    public function __construct(public MemberData $member, public array $restricted) {}
}
