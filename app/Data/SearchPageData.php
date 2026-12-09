<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Props of the Search page: the form as asked, and the first page of results (null until something is asked for). */
#[TypeScript]
final class SearchPageData extends Data
{
    public function __construct(public SearchQueryData $query, public ?SearchPage $results) {}
}
