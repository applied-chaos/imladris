<?php

declare(strict_types=1);

namespace App\Actions;

use App\Incidents\Capability;
use App\Incidents\Incident;
use App\Incidents\Standing;
use App\Models\Principal;
use Illuminate\Database\Eloquent\Builder;

/** Which Actions one Principal may see: those of Incidents where they hold `action.read`. Built per request; never keep one in a singleton. */
final readonly class ActionVisibility
{
    /** @param list<string> $incidentIds */
    private function __construct(private array $incidentIds) {}

    public static function of(Principal $principal): self
    {
        $standing = Standing::of($principal);
        $readable = Incident::query()->visibleTo($principal)->get()->filter(static fn (Incident $incident): bool => $standing->can(Capability::ActionRead, $incident));

        return new self(array_values($readable->map(static fn (Incident $incident): string => $incident->id)->all()));
    }

    /**
     * @param  Builder<Action>  $query
     * @return Builder<Action>
     */
    public function scope(Builder $query): Builder
    {
        return $query->whereIn('actions.incident_id', $this->incidentIds);
    }
}
