<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Access\RequiresCapability;
use App\Incidents\Incident;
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

    /** The Incident a `#[RequiresCapability]` attribute already resolved and authorised for this request. */
    protected function incident(Request $request): Incident
    {
        $incident = $request->attributes->get(RequiresCapability::REQUEST_KEY);
        assert($incident instanceof Incident);

        return $incident;
    }
}
