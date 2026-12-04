<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\Principal;
use Illuminate\Support\Facades\Date;
use Tests\TestCase;

use function Pest\Laravel\actingAs;

/** A browser session for `$principal` that passes `EnforceSessionPolicy` (fresh login, groups just checked). */
final class Web
{
    public static function as(Principal $principal): TestCase
    {
        $principal->forceFill(['groups_checked_at' => Date::now()])->save();

        return actingAs($principal, 'web')->withSession(['oidc.started_at' => Date::now()->getTimestamp()]);
    }
}
