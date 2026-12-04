<?php

declare(strict_types=1);

namespace App\Web;

use App\Data\EvidenceCitedByData;
use App\Data\EvidenceDetailPageData;
use App\Data\EvidenceMemberData;
use App\Evidence\CitedBy;
use App\Evidence\Evidence;
use App\Evidence\EvidenceAccess;
use App\Evidence\EvidenceViews;
use App\Evidence\UploadPath;
use App\Incidents\IncidentAccess;
use App\Models\Principal;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** The Evidence detail page: the item as this reader may see it, custody, who it is restricted to, and what cites it. */
final class EvidencePages
{
    public function __construct(private readonly CitedBy $citedBy) {}

    public function detail(IncidentAccess $access, Principal $principal, string $code): EvidenceDetailPageData
    {
        $item = Evidence::query()->where('incident_id', $access->incident->id)->where('code', $code)
            ->with(EvidenceViews::RELATIONS)->first() ?? throw new NotFoundHttpException('Evidence not found');
        $caps = Capabilities::of($access, $principal);

        return new EvidenceDetailPageData(
            EvidenceViews::for($access->incident, $principal, $access->role, [$item])[0],
            EvidenceViews::custody($item, $principal),
            $caps->leadPerson() ? EvidenceMemberData::forIncident($access->incident) : [],
            $caps->write(),
            $caps->manage(),
            UploadPath::threshold(),
            EvidenceAccess::mayRead($item, $principal) ? $this->citedBy->for($item) : new EvidenceCitedByData([]),
        );
    }
}
