<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Settings;

use App\Data\SystemTagsPageData;
use App\Http\Access\RequiresAdmin;
use App\Http\Controllers\Controller;
use App\Tags\TagCatalogue;
use Inertia\Inertia;
use Inertia\Response;

final class SystemTagsController extends Controller
{
    #[RequiresAdmin]
    public function __invoke(TagCatalogue $tags): Response
    {
        return Inertia::render('Settings/Tags', ['page' => new SystemTagsPageData($tags->system())]);
    }
}
