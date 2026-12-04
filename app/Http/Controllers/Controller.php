<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Incidents\IncidentAccess;
use App\Models\Principal;
use Illuminate\Http\Request;

abstract class Controller
{
    protected function principal(Request $request): Principal
    {
        $principal = $request->user();
        assert($principal instanceof Principal);

        return $principal;
    }

    /** The access `AuthoriseRoute` granted from the method's `#[RequiresRole]`. */
    protected function access(Request $request): IncidentAccess
    {
        $access = $request->attributes->get(IncidentAccess::class);
        assert($access instanceof IncidentAccess);

        return $access;
    }
}
