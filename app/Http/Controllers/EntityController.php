<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\BulkEntityResponse;
use App\Data\BulkEntityResult;
use App\Data\EntityData;
use App\Data\EntityMatchData;
use App\Data\EntityPage;
use App\Data\EntityRevisionData;
use App\Data\EntityRevisionPage;
use App\Data\SplitEntityResponse;
use App\Entities\Entities;
use App\Entities\Entity;
use App\Entities\EntityInput;
use App\Entities\EntityKind;
use App\Entities\EntityRevision;
use App\Entities\ImportStatus;
use App\Http\Access\RequiresCapabilityAnywhere;
use App\Http\Api\ApiException;
use App\Http\Api\CursorPage;
use App\Http\RequestInput;
use App\Http\Requests\BulkEntitiesRequest;
use App\Http\Requests\MergeEntityRequest;
use App\Http\Requests\RegisterEntityRequest;
use App\Http\Requests\ResolveEntityRequest;
use App\Http\Requests\ReviseEntityRequest;
use App\Http\Requests\SplitEntityRequest;
use App\Incidents\Capability;
use App\Revisions\RevisionContext;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The estate-wide Entity registry (ADR 0047). Entities belong to no one Incident, so access is a Capability held on any
 * Incident: `entity.read` to look, `entity.register` to add, `entity.manage` to revise.
 */
final class EntityController extends Controller
{
    public function __construct(private readonly Entities $entities) {}

    /**
     * The Entities, ordered by reference. `kind` filters by kind; `q` matches a name or an identifier value (any period).
     */
    #[Response(200, 'A page of Entities', type: 'EntityPage')]
    #[Response(403, 'Needs entity.read on some Incident')]
    #[RequiresCapabilityAnywhere(Capability::EntityRead)]
    public function index(Request $request): EntityPage
    {
        $request->validate(['kind' => ['sometimes', Rule::enum(EntityKind::class)], 'q' => ['sometimes', 'string', 'max:100']]);
        $page = CursorPage::of(
            $this->entities->listing($request->filled('kind') ? EntityKind::from($request->string('kind')->toString()) : null, $request->filled('q') ? $request->string('q')->toString() : null),
            $request,
            EntityData::fromEntity(...),
        );

        return new EntityPage($page['data'], $page['next_cursor']);
    }

    /**
     * Find the Entity that held `value` in `namespace` at `at` (default now). Never creates one: 404 `entity.not_found` when none did.
     */
    #[Response(200, 'The Entity', type: 'EntityData')]
    #[Response(403, 'Needs entity.read on some Incident')]
    #[Response(404, 'No Entity held that identifier at that time')]
    #[RequiresCapabilityAnywhere(Capability::EntityRead)]
    public function resolve(ResolveEntityRequest $request): EntityData
    {
        $entity = $this->entities->resolve($request->namespace(), $request->value(), $request->at());
        if ($entity === null) {
            throw new ApiException(404, 'entity.not_found', 'No Entity held that identifier at that time. Register one with POST /api/v1/entities if it is new.');
        }

        return EntityData::fromEntity($entity->load('current.author'));
    }

    /**
     * One Entity by UUID or reference (`ENT-1`). With `as_of` (an instant) it is the Entity as recorded then, 404 if not yet recorded.
     */
    #[Response(200, 'The Entity', type: 'EntityData')]
    #[Response(403, 'Needs entity.read on some Incident')]
    #[Response(404, 'No such Entity, or it was not recorded yet at as_of')]
    #[RequiresCapabilityAnywhere(Capability::EntityRead)]
    public function show(Request $request, Entity $entity): EntityData
    {
        $request->validate(['as_of' => ['sometimes', 'date']]);
        if (! $request->filled('as_of')) {
            return EntityData::fromEntity($entity->load('current.author'));
        }

        $revision = $entity->revisionAsOf(RequestInput::asOf($request) ?? CarbonImmutable::now('UTC'));
        if (! $revision instanceof EntityRevision) {
            throw new ApiException(404, 'entity.not_yet_recorded', 'This Entity had not been recorded at that time.');
        }

        return EntityData::fromRevision($entity, $revision->load('author'));
    }

    /**
     * Every Revision of the Entity, newest first: what it said, who recorded it, in which Agent Run and why.
     */
    #[Response(200, 'A page of Revisions', type: 'EntityRevisionPage')]
    #[Response(403, 'Needs entity.read on some Incident')]
    #[RequiresCapabilityAnywhere(Capability::EntityRead)]
    public function revisions(Request $request, Entity $entity): EntityRevisionPage
    {
        $page = CursorPage::of(EntityRevision::query()->where('record_id', $entity->id)->with('author')->orderByDesc('number'), $request, EntityRevisionData::fromRevision(...));

        return new EntityRevisionPage($page['data'], $page['next_cursor']);
    }

    /**
     * Register an Entity (`register_entity`). 409 `entity.identifier_clash` with the matches when an identifier is already active
     * on another Entity over an overlapping window: resolve first, and use that Entity.
     */
    #[Response(201, 'The Entity, at Revision 1', type: 'EntityData')]
    #[Response(403, 'Needs entity.register on some Incident')]
    #[Response(409, 'An identifier is active on another Entity', type: 'EntityClashData')]
    #[RequiresCapabilityAnywhere(Capability::EntityRegister)]
    public function store(RegisterEntityRequest $request): JsonResponse
    {
        $entity = $this->entities->register($request->payload(), RevisionContext::forRequest($request, $request->reason()));

        return response()->json(EntityData::fromEntity($entity->load('current.author')), 201);
    }

    /**
     * Register many Entities at once (up to 200), each on its own: an item whose identifiers already name exactly one Entity is
     * `existing` (so a re-run adds nothing), a conflicting one is `clash`, a malformed one `invalid`. The HTTP status is 200.
     */
    #[Response(200, 'A result per item, in order', type: 'BulkEntityResponse')]
    #[Response(403, 'Needs entity.register on some Incident')]
    #[RequiresCapabilityAnywhere(Capability::EntityRegister)]
    public function bulk(BulkEntitiesRequest $request): JsonResponse
    {
        $context = RevisionContext::forRequest($request, $request->reason());
        $results = [];
        foreach ($request->items() as $index => $item) {
            $validator = Validator::make($item, EntityInput::rules());
            EntityInput::check($validator);
            if ($validator->fails()) {
                /** @var array<string, list<string>> $errors */
                $errors = $validator->errors()->toArray();
                $results[] = new BulkEntityResult($index, ImportStatus::Invalid, null, [], $errors);

                continue;
            }

            /** @var array<string, mixed> $validated */
            $validated = $validator->validated();
            $outcome = $this->entities->import(EntityInput::payload($validated), $context);
            $results[] = new BulkEntityResult(
                $index,
                $outcome->status,
                $outcome->entity === null ? null : EntityData::fromEntity($outcome->entity->load('current.author')),
                array_map(EntityMatchData::fromMatch(...), $outcome->matches),
                [],
            );
        }

        $count = static fn (ImportStatus $status): int => count(array_filter($results, static fn (BulkEntityResult $r): bool => $r->status === $status));

        return response()->json(new BulkEntityResponse($results, $count(ImportStatus::Created), $count(ImportStatus::Existing), count($results) - $count(ImportStatus::Created) - $count(ImportStatus::Existing)));
    }

    /**
     * Record a new Revision of the Entity: send its whole new content, the Revision you read as `based_on`, and a reason.
     * 409 `version.stale` (with the current Entity) when the Entity has moved on; 409 `entity.identifier_clash` as for register.
     */
    #[Response(200, 'The Entity at its new Revision', type: 'EntityData')]
    #[Response(403, 'Needs entity.manage on some Incident')]
    #[Response(409, 'Stale based_on (StaleEntity) or an identifier clash (EntityClashData)', type: 'StaleEntity')]
    #[RequiresCapabilityAnywhere(Capability::EntityManage)]
    public function update(ReviseEntityRequest $request, Entity $entity): EntityData
    {
        $revised = $this->entities->revise($entity, $request->payload(), $request->basedOn(), RevisionContext::forRequest($request, $request->reason()));

        return EntityData::fromEntity($revised->load('current.author'));
    }

    /**
     * Merge this Entity (B) into `into` (A): references to B mean A from now on, and Entities already merged into B are pointed at A,
     * so redirects stay one hop. Needs a reason and the Revision of B you read (`based_on`). Nothing merges automatically; undo a wrong
     * merge with a split, never by deleting history. Merging again into the same Entity is a no-op (200).
     * 409 `entity.already_merged` (B points elsewhere), `entity.merge_target_merged` (A was itself merged: merge into its target), `version.stale`.
     */
    #[Response(200, 'B at its merging Revision, `merged_into` naming A', type: 'EntityData')]
    #[Response(403, 'Needs entity.manage on some Incident')]
    #[Response(409, 'Already merged elsewhere, target merged, or stale based_on (StaleEntity)', type: 'StaleEntity')]
    #[RequiresCapabilityAnywhere(Capability::EntityManage)]
    public function merge(MergeEntityRequest $request, Entity $entity): JsonResponse
    {
        $merged = $this->entities->merge($entity, $request->into(), $request->basedOn(), RevisionContext::forRequest($request, $request->reason()));

        return response()->json(EntityData::fromEntity($merged->load('current.author')));
    }

    /**
     * Split this Entity: create a new Entity holding the named identifiers (exact namespace, value and window; each must be held here) and
     * record a Revision here without them, both with the reason. Leaves at least one identifier. Splitting a merged Entity undoes the
     * merge (`{based_on, reason}` only): it is live again, as are Entities redirected through it, and `source` is the one it left.
     */
    #[Response(201, 'The Entity as revised, and the new (or restored) Entity', type: 'SplitEntityResponse')]
    #[Response(403, 'Needs entity.manage on some Incident')]
    #[Response(409, 'Merged Entity (ErrorData) or stale based_on (StaleEntity)', type: 'StaleEntity')]
    #[RequiresCapabilityAnywhere(Capability::EntityManage)]
    public function split(SplitEntityRequest $request, Entity $entity): JsonResponse
    {
        $result = $request->undoesMerge()
            ? $this->entities->unmerge($entity, $request->basedOn(), RevisionContext::forRequest($request, $request->reason()))
            : $this->entities->split($entity, $request->kind(), $request->name(), $request->description(), $request->moved(), $request->basedOn(), RevisionContext::forRequest($request, $request->reason()));

        return response()->json(new SplitEntityResponse(
            EntityData::fromEntity($result['source']->load('current.author')),
            EntityData::fromEntity($result['created']->load('current.author')),
        ), 201);
    }
}
