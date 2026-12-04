<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

/** Laravel skips CSRF checks while unit testing; this turns them back on and adds a POST route to hit. */
final class EnforcedCsrf extends PreventRequestForgery
{
    public static function enable(): void
    {
        Route::middleware('principal')->post('/api/_probe', fn () => response()->json(['ok' => true]));
        app()->bind(PreventRequestForgery::class, fn (): self => new self(app(), app(Encrypter::class)));
    }

    protected function runningUnitTests(): bool
    {
        return false;
    }
}
