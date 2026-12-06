<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\ManagedTagData;
use App\Data\StaleTag;
use App\Http\Access\RequiresAdmin;
use App\Http\Requests\StoreSystemTagRequest;
use App\Http\Requests\UpdateSystemTagRequest;
use App\Tags\TagCatalogue;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;

final class TagAdminController extends Controller
{
    public function __construct(private readonly TagCatalogue $tags) {}

    /**
     * The system-wide Tags (Admin only), with how many records carry each.
     */
    #[Response(200, 'The Tags', type: 'list<ManagedTagData>')]
    #[Response(403, 'Requires an Admin')]
    #[RequiresAdmin]
    public function index(): JsonResponse
    {
        return response()->json($this->tags->system());
    }

    /**
     * Create a system-wide Tag (Admin only). No Incident-local Tag may hold the name.
     */
    #[Response(201, 'The Tag', type: 'ManagedTagData')]
    #[Response(403, 'Requires an Admin')]
    #[RequiresAdmin]
    public function store(StoreSystemTagRequest $request): JsonResponse
    {
        return response()->json($this->tags->createSystem($request->name(), $request->colour(), $request->exportable(), $this->principal($request)), 201);
    }

    /**
     * Rename, recolour (`color: null` clears) or flag a system-wide Tag as exportable (Admin only). The built-in `key` Tag cannot be renamed.
     */
    #[Response(200, 'The Tag', type: 'ManagedTagData')]
    #[Response(409, 'Stale version; the body carries the current Tag', type: StaleTag::class)]
    #[Response(403, 'Requires an Admin')]
    #[RequiresAdmin]
    public function update(UpdateSystemTagRequest $request, string $name): ManagedTagData
    {
        return $this->tags->updateSystem($name, $request->integer('version'), $request->changes(), $this->principal($request));
    }
}
