<?php

declare(strict_types=1);

namespace App\Observations\Merge;

use App\Observations\Kind;

final class ExposuresParticipant extends ReferrersParticipant
{
    public function __construct()
    {
        parent::__construct([Kind::Exposure], 'target');
    }

    public function name(): string
    {
        return 'exposures';
    }

    public function label(): string
    {
        return 'Exposures';
    }

    /** @return list<Kind> */
    public function kinds(): array
    {
        return [Kind::Host, Kind::Service, Kind::Software];
    }

    public function order(): int
    {
        return 30;
    }
}
