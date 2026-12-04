<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Principal;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\HorizonApplicationServiceProvider;

final class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /** Horizon is for Admins only (ADR 0014). */
    protected function gate(): void
    {
        Gate::define('viewHorizon', static fn (Principal $principal): bool => $principal->is_admin);
    }
}
