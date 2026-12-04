<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class PurgeRequestedData extends Data
{
    /** @param  string  $code  poll `GET /api/admin/retention/tombstones/{code}` until `bytes_removed` is true */
    public function __construct(public string $code) {}
}
