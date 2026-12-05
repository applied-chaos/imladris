<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\PrincipalChoiceData;
use App\Data\PrincipalDirectoryData;
use App\Http\Requests\PrincipalDirectoryRequest;
use App\Incidents\IncidentMember;
use App\Incidents\Role;
use App\Models\Principal;
use App\Models\PrincipalKind;
use Dedoc\Scramble\Attributes\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class PrincipalDirectoryController extends Controller
{
    /**
     * Search people by username or display name for the Add member picker. Only an Admin or a Lead of some Incident may list, and only people appear, never Agents.
     */
    #[Response(200, 'People matching the search, ordered by username', type: 'PrincipalDirectoryData')]
    public function __invoke(PrincipalDirectoryRequest $request): PrincipalDirectoryData
    {
        $caller = $this->principal($request);
        $allowed = $caller->kind === PrincipalKind::Human
            && ($caller->is_admin || IncidentMember::query()->where('principal_id', $caller->id)->where('role', Role::Lead)->exists());
        if (! $allowed) {
            throw new AccessDeniedHttpException('Only an Admin or a Lead can list people');
        }
        $needle = trim($request->string('q')->toString());
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($needle)).'%';
        $limit = $request->integer('limit', 20);

        $people = Principal::query()->where('kind', PrincipalKind::Human)
            ->when($needle !== '', static fn ($q) => $q->where(static fn ($w) => $w->whereRaw('lower(username) like ?', [$like])->orWhereRaw('lower(display_name) like ?', [$like])->orWhereRaw('lower(preferred_name) like ?', [$like])))
            ->orderBy('username')->limit($limit)->get();

        return new PrincipalDirectoryData(array_values($people->map(static fn (Principal $p): PrincipalChoiceData => new PrincipalChoiceData($p->username, $p->effectiveName()))->all()));
    }
}
