<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Citations\Citations;
use App\Citations\ClaimCitations;
use App\Citations\ClaimType;
use App\Http\Controllers\Concerns\CitesClaims;
use App\Incidents\Incident;
use App\Observations\Observation;
use App\Observations\ObservationPresenter;
use App\Observations\Observations;

final class ObservationCitationController extends Controller
{
    use CitesClaims;

    public function __construct(
        private readonly Observations $observations,
        private readonly Citations $citations,
        private readonly ClaimCitations $claimCitations,
        private readonly ObservationPresenter $presenter,
    ) {}

    protected function claimType(): ClaimType
    {
        return ClaimType::Observation;
    }

    protected function claim(Incident $incident, string $code): Observation
    {
        return $this->observations->find($incident, $code);
    }
}
