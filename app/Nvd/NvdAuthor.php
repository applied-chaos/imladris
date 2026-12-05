<?php

declare(strict_types=1);

namespace App\Nvd;

use App\Models\Principal;

/** Who a Mirror refresh is recorded as: whoever asked, else the configured user, else the oldest Admin. */
final class NvdAuthor
{
    public static function resolve(?string $requestedBy): ?Principal
    {
        if ($requestedBy !== null) {
            return Principal::query()->find($requestedBy);
        }
        $name = config('nvd.author');
        if (is_string($name) && $name !== '') {
            return Principal::query()->where('username', $name)->first();
        }

        return Principal::query()->where('is_admin', true)->orderBy('created_at')->first();
    }
}
