<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Settings;

use App\Data\AgentData;
use App\Http\Access\RequiresAdmin;
use App\Http\Api\CursorPage;
use App\Http\Controllers\Controller;
use App\Models\Principal;
use App\Models\PrincipalKind;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class AgentsController extends Controller
{
    #[RequiresAdmin]
    public function __invoke(Request $request): Response
    {
        $agents = Principal::query()->where('kind', PrincipalKind::Agent->value)->orderBy('created_at')->orderBy('id')->limit(CursorPage::MAX_LIMIT)->get();

        return Inertia::render('Settings/Agents', ['agents' => $agents->map(AgentData::fromAgent(...))->all()]);
    }
}
