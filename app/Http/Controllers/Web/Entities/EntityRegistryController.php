<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Entities;

use App\Data\EntityData;
use App\Entities\Entities;
use App\Entities\EntityKind;
use App\Http\Access\RequiresCapabilityAnywhere;
use App\Http\Api\CursorPage;
use App\Http\Controllers\Controller;
use App\Incidents\Capability;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class EntityRegistryController extends Controller
{
    public function __construct(private readonly Entities $entities) {}

    #[RequiresCapabilityAnywhere(Capability::EntityRead)]
    public function __invoke(Request $request): Response
    {
        $request->validate(['kind' => ['sometimes', 'nullable', Rule::enum(EntityKind::class)], 'q' => ['sometimes', 'nullable', 'string', 'max:100']]);
        $kind = $request->filled('kind') ? EntityKind::from($request->string('kind')->toString()) : null;
        $text = $request->filled('q') ? $request->string('q')->toString() : null;
        $page = CursorPage::of($this->entities->listing($kind, $text), $request, EntityData::fromEntity(...));

        return Inertia::render('Entities/Registry', [
            'entities' => $page['data'],
            'next_cursor' => $page['next_cursor'],
            'filters' => ['kind' => $kind, 'q' => $text ?? ''],
        ]);
    }
}
