<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Citations\Citations;
use App\Citations\ClaimCitations;
use App\Citations\ClaimType;
use App\Http\Controllers\Concerns\CitesClaims;
use App\Incidents\Incident;
use App\Indicators\Indicator;
use App\Indicators\Indicators;
use App\Observations\ObservationPresenter;

final class IndicatorCitationController extends Controller
{
    use CitesClaims;

    public function __construct(
        private readonly Indicators $indicators,
        private readonly Citations $citations,
        private readonly ClaimCitations $claimCitations,
        private readonly ObservationPresenter $presenter,
    ) {}

    protected function claimType(): ClaimType
    {
        return ClaimType::Indicator;
    }

    protected function claim(Incident $incident, string $code): Indicator
    {
        return $this->indicators->find($incident, $code);
    }
}
