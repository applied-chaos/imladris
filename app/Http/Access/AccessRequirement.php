<?php

declare(strict_types=1);

namespace App\Http\Access;

use App\Models\Principal;
use Illuminate\Http\Request;

/**
 * Declared as an attribute on a controller method and enforced by AuthoriseRoute before the FormRequest validates,
 * so a caller who may not touch the route learns nothing from its validation errors.
 */
interface AccessRequirement
{
    /** Throws the 403 or 404 the route owes this Principal. */
    public function check(Request $request, Principal $principal): void;
}
