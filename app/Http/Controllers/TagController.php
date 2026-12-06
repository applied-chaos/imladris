<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Evidence\Evidence;
use App\Evidence\EvidenceAccess;
use App\Http\Access\RequiresRole;
use App\Http\Requests\ApplyTagRequest;
use App\Incidents\Incident;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Models\Principal;
use App\Records\Record;
use App\Tags\Taggable;
use App\Tags\TaggableFinder;
use App\Tags\Tags;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class TagController extends Controller
{
    public function __construct(private readonly Tags $tags, private readonly TaggableFinder $finder) {}

    /**
     * List the Tags available in the Incident.
     */
    #[Response(200, 'The Tags', type: 'list<TagData>')]
    public function index(Request $request, string $code): JsonResponse
    {
        $access = IncidentAccess::require($this->principal($request), $code, Role::Viewer);

        return response()->json($this->tags->available($access->incident));
    }

    /**
     * Tag a record (Event, Observation, Finding, Indicator, Course of Action, Relationship, Verdict, Reference Link,
     * Evidence or Clock Skew by its code); an unknown name creates an Incident-local Tag. Verdict-value names are
     * refused, and Restricted Evidence needs the access its content does.
     */
    #[Response(200, 'The record\'s Tags', type: 'list<TagData>')]
    #[RequiresRole(Role::Analyst)]
    public function tag(ApplyTagRequest $request, string $code, string $record): JsonResponse
    {
        $access = $this->access($request);
        $principal = $this->principal($request);
        $item = $this->resolve($request, $access->incident, $record, $principal);

        return response()->json($this->tags->apply($access->incident, $item, $request->name(), $request->colour(), $principal));
    }

    /**
     * Untag a record.
     */
    #[Response(200, 'The record\'s Tags', type: 'list<TagData>')]
    #[RequiresRole(Role::Analyst)]
    public function untag(Request $request, string $code, string $record, string $name): JsonResponse
    {
        $access = $this->access($request);
        $principal = $this->principal($request);
        $item = $this->resolve($request, $access->incident, $record, $principal);

        return response()->json($this->tags->remove($access->incident, $item, $name, $principal));
    }

    private function resolve(Request $request, Incident $incident, string $code, Principal $principal): Record
    {
        $default = $request->route()?->defaults['taggable'] ?? null;
        $type = is_string($default) ? Taggable::tryFrom($default) : null;
        $type ?? throw new NotFoundHttpException('Unknown taggable type');
        $item = $this->finder->find($type, $incident, $code);
        if ($item instanceof Evidence) {
            EvidenceAccess::requireRead($item, $principal);
        }

        return $item;
    }
}
