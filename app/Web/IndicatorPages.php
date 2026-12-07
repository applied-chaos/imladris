<?php

declare(strict_types=1);

namespace App\Web;

use App\Data\IndicatorFormPageData;
use App\Data\IndicatorListData;
use App\Data\IndicatorListPageData;
use App\Data\IndicatorPageData;
use App\Filters\FilterException;
use App\Incidents\IncidentAccess;
use App\Indicators\Indicators;
use App\Indicators\IndicatorViews;
use App\Indicators\PatternType;
use App\Indicators\Validity;
use App\Models\Principal;
use App\Models\PrincipalKind;

/** The Indicator pages' data, built from the services the API controller uses. */
final class IndicatorPages
{
    public function __construct(private readonly Indicators $indicators, private readonly IndicatorViews $views) {}

    public function list(IncidentAccess $access, Principal $viewer, ?PatternType $type, ?Validity $valid, string $filter, Paging $paging): IndicatorListPageData
    {
        $error = null;
        try {
            $list = $this->views->list($access->incident, $type, $valid, $filter);
        } catch (FilterException $e) {
            $error = $e->getMessage();
            $list = new IndicatorListData([], $this->views->list($access->incident, null, null)->counts);
        }
        $page = $paging->slice($list->items);

        return new IndicatorListPageData(new IndicatorListData($page['rows'], $list->counts), $type, $valid, $filter, $error, Capabilities::of($access, $viewer)->write(), $page['total'], $page['offset'], $paging->limit);
    }

    public function show(IncidentAccess $access, Principal $viewer, string $code): IndicatorPageData
    {
        $indicator = $this->indicators->find($access->incident, $code);

        return new IndicatorPageData($this->views->detail($access->incident, $indicator, $viewer), Capabilities::of($access, $viewer)->write());
    }

    public function form(IncidentAccess $access, Principal $viewer, ?string $code): IndicatorFormPageData
    {
        $detail = $code === null ? null : $this->views->detail($access->incident, $this->indicators->find($access->incident, $code), $viewer);

        return new IndicatorFormPageData($detail, $viewer->kind === PrincipalKind::Agent);
    }
}
