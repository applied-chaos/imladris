<?php

declare(strict_types=1);

namespace App\Web;

use App\Data\TagsPageData;
use App\Incidents\IncidentAccess;
use App\Models\Principal;
use App\Tags\TagCatalogue;

/** The Incident Tags page, built from the catalogue the API controller uses. */
final class TagPages
{
    public function __construct(private readonly TagCatalogue $tags) {}

    public function for(IncidentAccess $access, Principal $principal): TagsPageData
    {
        return new TagsPageData($this->tags->forIncident($access->incident), Capabilities::of($access, $principal)->manage());
    }
}
