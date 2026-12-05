<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\CourseOfAction;
use App\Actions\CourseOfActions;
use App\Citations\Citations;
use App\Citations\ClaimCitations;
use App\Citations\ClaimType;
use App\Http\Controllers\Concerns\CitesClaims;
use App\Incidents\Incident;
use App\Observations\ObservationPresenter;

final class CourseOfActionCitationController extends Controller
{
    use CitesClaims;

    public function __construct(
        private readonly CourseOfActions $actions,
        private readonly Citations $citations,
        private readonly ClaimCitations $claimCitations,
        private readonly ObservationPresenter $presenter,
    ) {}

    protected function claimType(): ClaimType
    {
        return ClaimType::CourseOfAction;
    }

    protected function claim(Incident $incident, string $code): CourseOfAction
    {
        return $this->actions->find($incident, $code);
    }
}
