<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Health\CheckHealth;
use App\Health\CheckStatus;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;

final class HealthController extends Controller
{
    /**
     * Report whether PostgreSQL, Valkey and the queue are reachable.
     */
    #[Response(200, 'Every dependency is reachable', type: 'HealthReport')]
    #[Response(503, 'At least one dependency is failing', type: 'HealthReport')]
    public function __invoke(CheckHealth $check): JsonResponse
    {
        $report = $check();

        return response()->json($report, $report->status === CheckStatus::Ok ? 200 : 503);
    }
}
