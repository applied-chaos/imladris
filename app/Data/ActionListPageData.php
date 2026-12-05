<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ActionListPageData extends Data
{
    public function __construct(public CourseOfActionListData $list, public bool $can_write) {}
}
