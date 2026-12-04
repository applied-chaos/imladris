<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Citations\Citations;
use App\Citations\ClaimCitations;
use App\Citations\ClaimType;
use App\Http\Controllers\Concerns\CitesClaims;
use App\Incidents\Incident;
use App\Observations\ObservationPresenter;
use App\Records\Record;
use App\Timeline\Event;
use App\Timeline\Events;

final class EventCitationController extends Controller
{
    use CitesClaims;

    public function __construct(
        private readonly Events $events,
        private readonly Citations $citations,
        private readonly ClaimCitations $claimCitations,
        private readonly ObservationPresenter $presenter,
    ) {}

    protected function claimType(): ClaimType
    {
        return ClaimType::Event;
    }

    protected function claim(Incident $incident, string $code): Event
    {
        return $this->events->find($incident, $code);
    }

    protected function beforeCite(Record $claim): void
    {
        assert($claim instanceof Event);
        Events::refuseStatusChange($claim);
    }
}
