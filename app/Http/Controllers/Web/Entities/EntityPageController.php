<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Entities;

use App\Data\EntityData;
use App\Data\EntityRevisionData;
use App\Entities\Entity;
use App\Entities\EntityRevision;
use App\Http\Access\RequiresCapabilityAnywhere;
use App\Http\Controllers\Controller;
use App\Incidents\Capability;
use Inertia\Inertia;
use Inertia\Response;

final class EntityPageController extends Controller
{
    private const int HISTORY_LIMIT = 200;

    #[RequiresCapabilityAnywhere(Capability::EntityRead)]
    public function __invoke(Entity $entity): Response
    {
        $revisions = EntityRevision::query()->where('record_id', $entity->id)->with('author')->orderByDesc('number')->limit(self::HISTORY_LIMIT)->get();

        return Inertia::render('Entities/Show', [
            'entity' => EntityData::fromEntity($entity->load('current.author')),
            'revisions' => $revisions->map(EntityRevisionData::fromRevision(...))->all(),
        ]);
    }
}
