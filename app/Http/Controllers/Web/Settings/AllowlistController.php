<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Settings;

use App\Auth\Allowlist\Allowlist;
use App\Http\Access\RequiresAdmin;
use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

final class AllowlistController extends Controller
{
    #[RequiresAdmin]
    public function __invoke(Allowlist $allowlist): Response
    {
        return Inertia::render('Settings/Allowlist', ['allowlist' => $allowlist->data()]);
    }
}
