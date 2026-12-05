<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** 409 body: the edit used a stale version; `current` is the stored Course of Action. */
#[TypeScript]
final class StaleCourseOfAction extends Data
{
    public function __construct(public string $message, public CourseOfActionData $current) {}
}
