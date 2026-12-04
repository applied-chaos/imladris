<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Health\CheckHealth;
use Inertia\Inertia;
use Inertia\Response;

final class HomeController extends Controller
{
    public function __invoke(CheckHealth $check): Response
    {
        return Inertia::render('Home', ['health' => $check()]);
    }
}
