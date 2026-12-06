<?php

declare(strict_types=1);

namespace App\Web;

use App\Data\EventDetailData;
use App\Incidents\IncidentAccess;
use App\Models\Principal;
use App\Timeline\Events;
use App\Timeline\EventViews;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class TimelinePages
{
    public function __construct(private readonly Events $events, private readonly EventViews $views) {}

    public function openEvent(IncidentAccess $access, Principal $viewer, ?string $code): ?EventDetailData
    {
        if ($code === null) {
            return null;
        }
        try {
            return $this->views->detail($access->incident, $this->events->find($access->incident, $code), $viewer);
        } catch (NotFoundHttpException) {
            return null;
        }
    }
}
