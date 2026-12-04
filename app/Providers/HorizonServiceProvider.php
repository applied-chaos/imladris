<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Principal;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\HorizonApplicationServiceProvider;

final class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /** Closed outside local until the auth ticket grants it to the Admin group (ADR 0014). */
    protected function gate(): void
    {
        Gate::define('viewHorizon', static fn (Principal $principal): bool => $principal->is_admin);
    }
}
