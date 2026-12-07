<?php

declare(strict_types=1);

namespace App\Web;

use App\Data\EvidenceCitedByData;
use App\Data\EvidenceCountsData;
use App\Data\EvidenceDetailPageData;
use App\Data\EvidenceListPageData;
use App\Data\EvidenceMemberData;
use App\Evidence\CitedBy;
use App\Evidence\Evidence;
use App\Evidence\EvidenceAccess;
use App\Evidence\EvidenceViews;
use App\Evidence\UploadPath;
use App\Filters\FilterException;
use App\Incidents\IncidentAccess;
use App\Models\Principal;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** The Evidence list, one page at a time; the detail page:the item as this reader may see it, custody, who it is restricted to, and what cites it. */
final class EvidencePages
{
    public function __construct(private readonly CitedBy $citedBy) {}

    public function list(IncidentAccess $access, Principal $principal, string $filter, Paging $paging): EvidenceListPageData
    {
        $canAdd = Capabilities::of($access, $principal)->write();
        try {
            $query = EvidenceViews::listQuery($access->incident, $principal, $filter);
        } catch (FilterException $e) {
            return new EvidenceListPageData([], $canAdd, 0, 0, $paging->limit, new EvidenceCountsData, $filter, $e->getMessage());
        }
        $counts = $this->counts($principal, array_values((clone $query)->setEagerLoads([])->get([$query->qualifyColumn('id'), $query->qualifyColumn('status')])->all()));
        $page = $paging->query($query);

        return new EvidenceListPageData(EvidenceViews::for($access->incident, $principal, $access->role, $page['rows']), $canAdd, $page['total'], $page['offset'], $paging->limit, $counts, $filter);
    }

    /** @param  list<Evidence>  $items  every matching item, only `id` and `status` loaded */
    private function counts(Principal $principal, array $items): EvidenceCountsData
    {
        $ids = array_map(static fn (Evidence $e): string => $e->id, $items);
        $restricted = count(EvidenceAccess::named($ids));
        $hidden = array_flip(EvidenceAccess::hiddenFrom($principal, $ids));
        $by = [];
        foreach ($items as $item) {
            if (! isset($hidden[$item->id])) {
                $by[$item->status->value] = ($by[$item->status->value] ?? 0) + 1;
            }
        }

        return new EvidenceCountsData($by['registered'] ?? 0, $by['pending'] ?? 0, $by['failed'] ?? 0, $restricted);
    }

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
