<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Entities;

use App\Data\EntityData;
use App\Entities\Entities;
use App\Http\Access\RequiresCapabilityAnywhere;
use App\Http\Api\CursorPage;
use App\Http\Controllers\Controller;
use App\Http\Requests\EntityRegistryRequest;
use App\Incidents\Capability;
use Inertia\Inertia;
use Inertia\Response;

final class EntityRegistryController extends Controller
{
    public function __construct(private readonly Entities $entities) {}

    #[RequiresCapabilityAnywhere(Capability::EntityRead)]
    public function __invoke(EntityRegistryRequest $request): Response
    {
        $kind = $request->kind();
        $text = $request->text();
        $page = CursorPage::of($this->entities->listing($kind, $text), $request, EntityData::fromEntity(...));

        return Inertia::render('Entities/Registry', [
            'entities' => $page['data'],
            'next_cursor' => $page['next_cursor'],
            'filters' => ['kind' => $kind, 'q' => $text ?? ''],
        ]);
    }
}
