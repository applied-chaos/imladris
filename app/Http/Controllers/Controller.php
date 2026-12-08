<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Principal;
use Illuminate\Http\Request;

abstract class Controller
{
    protected function principal(Request $request): Principal
    {
        $principal = $request->user();
        assert($principal instanceof Principal);

        return $principal;
    }
}
