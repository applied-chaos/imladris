<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One Course of Action's page. `can_write` follows the closed-Incident rule. */
#[TypeScript]
final class ActionPageData extends Data
{
    public function __construct(public CourseOfActionDetailData $detail, public bool $can_write) {}
}
