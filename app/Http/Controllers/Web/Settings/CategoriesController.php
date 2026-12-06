<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Settings;

use App\Categories\Categories;
use App\Data\CategoryData;
use App\Data\CategorySettingsData;
use App\Http\Access\RequiresAdmin;
use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

final class CategoriesController extends Controller
{
    #[RequiresAdmin]
    public function __invoke(Categories $categories): Response
    {
        return Inertia::render('Settings/Categories', [
            'settings' => new CategorySettingsData(
                array_values($categories->list(includeRetired: true)->map(CategoryData::fromCategory(...))->all()),
            ),
        ]);
    }
}
