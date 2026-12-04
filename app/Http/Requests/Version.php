<?php

declare(strict_types=1);

namespace App\Http\Requests;

/** The optimistic-lock `version` every change or removal sends back. */
final class Version
{
    /** @return list<string> */
    public static function rule(): array
    {
        return ['required', 'integer', 'min:1'];
    }
}
