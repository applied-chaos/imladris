<?php

declare(strict_types=1);

namespace App\Http\Requests;

final class RegisterEntityRequest extends EntityPayloadRequest
{
    protected function reasonRules(): array
    {
        return ['nullable', 'string', 'max:1000'];
    }
}
