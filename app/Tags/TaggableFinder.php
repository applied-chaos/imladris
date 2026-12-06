<?php

declare(strict_types=1);

namespace App\Tags;

use App\Actions\CourseOfActions;
use App\Evidence\Evidence;
use App\Findings\Findings;
use App\Incidents\Incident;
use App\Indicators\Indicators;
use App\Observations\Observations;
use App\Observations\Relationships;
use App\Observations\Verdicts;
use App\Records\Record;
use App\ReferenceData\ReferenceLinks;
use App\Timeline\ClockSkew;
use App\Timeline\Events;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class TaggableFinder
{
    /** @throws NotFoundHttpException */
    public function find(Taggable $type, Incident $incident, string $code): Record
    {
        return match ($type) {
            Taggable::Event => app(Events::class)->find($incident, $code),
            Taggable::Observation => app(Observations::class)->find($incident, $code),
            Taggable::Finding => app(Findings::class)->find($incident, $code),
            Taggable::Indicator => app(Indicators::class)->find($incident, $code),
            Taggable::CourseOfAction => app(CourseOfActions::class)->find($incident, $code),
            Taggable::Relationship => app(Relationships::class)->find($incident, $code),
            Taggable::Verdict => app(Verdicts::class)->find($incident, $code),
            Taggable::ReferenceLink => app(ReferenceLinks::class)->find($incident, $code),
            Taggable::Evidence => Evidence::query()->where('incident_id', $incident->id)->where('code', $code)->first()
                ?? throw new NotFoundHttpException('Evidence not found'),
            Taggable::ClockSkew => ClockSkew::query()->where('incident_id', $incident->id)->where('code', $code)->first()
                ?? throw new NotFoundHttpException('Clock Skew not found'),
        };
    }
}
