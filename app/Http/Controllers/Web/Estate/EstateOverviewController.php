<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Estate;

use App\Entities\Entities;
use App\Estate\EstateFilter;
use App\Estate\EstateOverview;
use App\Estate\StateDimension;
use App\Http\Access\RequiresCapabilityAnywhere;
use App\Http\Controllers\Controller;
use App\Http\Requests\EstateRequest;
use App\Incidents\Capability;
use Inertia\Inertia;
use Inertia\Response;

final class EstateOverviewController extends Controller
{
    public function __construct(private readonly Entities $entities) {}

    #[RequiresCapabilityAnywhere(Capability::EntityRead)]
    public function __invoke(EstateRequest $request): Response
    {
        $filter = $request->filter();
        $page = EstateOverview::for($this->principal($request), $filter, $this->entities)->page($request);

        return Inertia::render('Estate/Overview', [
            'rows' => $page->data,
            'next_cursor' => $page->next_cursor,
            'filters' => [
                'kind' => $filter->kind,
                'q' => $filter->text ?? '',
                'pending' => $filter->pending,
                'vulnerable' => $filter->vulnerable,
                'values' => $this->values($filter),
            ],
        ]);
    }

    /** @return array<string, string> the value asked for per dimension, empty when none */
    private function values(EstateFilter $filter): array
    {
        $values = [];
        foreach (StateDimension::cases() as $dimension) {
            $values[$dimension->value] = '';
        }
        foreach ($filter->readings as [$dimension, $value]) {
            $values[$dimension->value] = $value->value;
        }

        return $values;
    }
}
