<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Entities;

use App\Actions\Action;
use App\Actions\ActionListing;
use App\Actions\ActionPresenter;
use App\Actions\ActionVisibility;
use App\Data\ActionPage;
use App\Data\EntityData;
use App\Data\EntityRevisionData;
use App\Data\ObservationData;
use App\Data\ObservationPage;
use App\Entities\Entity;
use App\Entities\EntityRevision;
use App\Http\Access\RequiresCapabilityAnywhere;
use App\Http\Api\CursorPage;
use App\Http\Controllers\Controller;
use App\Incidents\Capability;
use App\Observations\ClockSkew\SkewLookup;
use App\Observations\Observation;
use App\Observations\ObservationListing;
use App\Observations\ObservationVisibility;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class EntityPageController extends Controller
{
    private const int HISTORY_LIMIT = 200;

    #[RequiresCapabilityAnywhere(Capability::EntityRead)]
    public function __invoke(Request $request, Entity $entity): Response
    {
        $revisions = EntityRevision::query()->where('record_id', $entity->id)->with('author')->orderByDesc('number')->limit(self::HISTORY_LIMIT)->get();

        $viewing = ObservationVisibility::of($this->principal($request));
        $skew = new SkewLookup;
        $page = CursorPage::of(
            ObservationListing::query($viewing, entity: $entity),
            $request,
            fn (Observation $o): ObservationData => ObservationData::forViewing($o, $viewing, false, $skew),
        );

        $actions = CursorPage::of(ActionListing::query(ActionVisibility::of($this->principal($request)), entity: $entity), $request, static fn (Action $action): Action => $action);

        return Inertia::render('Entities/Show', [
            'actions' => new ActionPage(ActionPresenter::for($this->principal($request))->current($actions['data']), $actions['next_cursor']),
            'observations' => new ObservationPage($page['data'], $page['next_cursor']),
            'entity' => EntityData::fromEntity($entity->load('current.author')),
            'revisions' => $revisions->map(EntityRevisionData::fromRevision(...))->all(),
        ]);
    }
}
