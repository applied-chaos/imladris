<?php

declare(strict_types=1);

use App\Incidents\Incident;
use App\Incidents\IncidentAccess;
use App\Models\Principal;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('incident.{code}', static function (Principal $principal, string $code): bool {
    $incident = Incident::query()->where('code', $code)->first();

    return $incident !== null && IncidentAccess::roleOf($principal, $incident) !== null;
}, ['guards' => ['web']]);
