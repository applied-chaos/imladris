<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Categories\Categories;
use App\Categories\CategorySubject;
use App\Data\CategoryData;
use App\Data\StaleCategory;
use App\Http\Access\RequiresAdmin;
use App\Http\Requests\AddCategoryRequest;
use App\Http\Requests\CategoryListRequest;
use App\Http\Requests\UpdateCategoryRequest;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;

final class CategoryController extends Controller
{
    public function __construct(private readonly Categories $categories) {}

    /**
     * The Category lists, as pickers show them: retired entries are left out unless `include_retired` is true. Filter by `subject` (event, observation) and `kind` (an Observation kind).
     */
    #[Response(200, 'The Categories', type: 'list<CategoryData>')]
    public function index(CategoryListRequest $request): JsonResponse
    {
        $this->principal($request);

        return $this->respond($request, includeRetired: $request->boolean('include_retired'));
    }

    /**
     * Every Category including retired ones (Admin only).
     */
    #[Response(200, 'The Categories', type: 'list<CategoryData>')]
    #[Response(403, 'Requires an Admin')]
    #[RequiresAdmin]
    public function manage(CategoryListRequest $request): JsonResponse
    {
        return $this->respond($request, includeRetired: true);
    }

    /**
     * Add a Category to a list (Admin only). Events have one list; each Observation kind has its own and `kind` is required for it. A kind with no Category has no list.
     */
    #[Response(201, 'The Category', type: 'CategoryData')]
    #[Response(403, 'Requires an Admin')]
    #[RequiresAdmin]
    public function store(AddCategoryRequest $request): JsonResponse
    {
        $category = $this->categories->add($request->subject(), $request->kind(), $request->name(), $this->principal($request));

        return response()->json(CategoryData::fromCategory($category), 201);
    }

    /**
     * Retire or reinstate a Category (Admin only). Send the `version` you read. A retired Category cannot be set but stays on records that hold it. Categories are never renamed or deleted.
     */
    #[Response(200, 'The Category', type: 'CategoryData')]
    #[Response(409, 'Stale version; the body carries the current Category', type: StaleCategory::class)]
    #[Response(403, 'Requires an Admin')]
    #[RequiresAdmin]
    public function update(UpdateCategoryRequest $request, string $category): CategoryData
    {
        return CategoryData::fromCategory(
            $this->categories->setRetired($category, $request->integer('version'), $request->boolean('retired'), $this->principal($request)),
        );
    }

    private function respond(CategoryListRequest $request, bool $includeRetired): JsonResponse
    {
        $kind = $request->has('kind') ? $request->string('kind')->toString() : null;
        $list = $this->categories->list($request->enum('subject', CategorySubject::class), $kind, $includeRetired);

        return response()->json($list->map(CategoryData::fromCategory(...))->values()->all());
    }
}
