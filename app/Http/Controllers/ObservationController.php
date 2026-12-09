<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\BulkObservationResponse;
use App\Data\ObservationData;
use App\Data\ObservationIssueData;
use App\Data\ObservationPage;
use App\Data\ObservationResult;
use App\Entities\Entity;
use App\Evidence\EvidenceItem;
use App\Http\Access\RequiresCapability;
use App\Http\Access\RequiresCapabilityAnywhere;
use App\Http\Api\ApiException;
use App\Http\Api\CursorPage;
use App\Incidents\Capability;
use App\Incidents\Incident;
use App\Observations\ClockSkew\SkewLookup;
use App\Observations\Observation;
use App\Observations\ObservationListing;
use App\Observations\ObservationParser;
use App\Observations\Observations;
use App\Observations\ObservationVisibility;
use App\Observations\SubmitStatus;
use App\Ocsf\OcsfIssue;
use App\Revisions\RevisionContext;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use JsonException;
use stdClass;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Observations of one Incident (ADR 0045, 0049). They are immutable: there is no update or delete, only submission.
 */
final class ObservationController extends Controller
{
    public const int MAX_BULK = 500;

    public function __construct(private readonly ObservationParser $parser, private readonly Observations $observations) {}

    /**
     * The Incident's Observations, by reference. `evidence` (EVD-1) keeps those citing that Item, `entity` (ENT-1) those about
     * that Entity (and any merged into it), `class_uid` one OCSF class. Event and source fields are left out of lists.
     */
    #[Response(200, 'A page of Observations', type: 'ObservationPage')]
    #[Response(403, 'Needs observation.read on the Incident')]
    #[RequiresCapability(Capability::ObservationRead)]
    public function index(Request $request, string $incident): ObservationPage
    {
        $request->validate(['evidence' => ['sometimes', 'string'], 'entity' => ['sometimes', 'string'], 'class_uid' => ['sometimes', 'integer', 'min:0']]);
        $on = $this->incident($request);
        $visibility = ObservationVisibility::of($this->principal($request));
        $evidence = $request->filled('evidence') ? EvidenceItem::query()->where('incident_id', $on->id)->whereIdOrReference($request->string('evidence')->toString())->first() : null;
        $entity = $request->filled('entity') ? Entity::findByIdOrReference($request->string('entity')->toString()) : null;
        if (($request->filled('evidence') && $evidence === null) || ($request->filled('entity') && $entity === null)) {
            return new ObservationPage([], null);
        }

        $skew = new SkewLookup;
        $page = CursorPage::of(
            ObservationListing::query($visibility, $on, $evidence, $entity, $request->filled('class_uid') ? $request->integer('class_uid') : null),
            $request,
            static fn (Observation $o): ObservationData => ObservationData::forViewing($o, $visibility, false, $skew),
        );

        return new ObservationPage($page['data'], $page['next_cursor']);
    }

    /**
     * Observations about the Entity (and any merged into it) across every Incident the caller can read, by reference.
     */
    #[Response(200, 'A page of Observations', type: 'ObservationPage')]
    #[Response(403, 'Needs entity.read on some Incident')]
    #[RequiresCapabilityAnywhere(Capability::EntityRead)]
    public function forEntity(Request $request, Entity $entity): ObservationPage
    {
        $visibility = ObservationVisibility::of($this->principal($request));
        $skew = new SkewLookup;
        $page = CursorPage::of(
            ObservationListing::query($visibility, entity: $entity),
            $request,
            static fn (Observation $o): ObservationData => ObservationData::forViewing($o, $visibility, false, $skew),
        );

        return new ObservationPage($page['data'], $page['next_cursor']);
    }

    /**
     * One Observation by UUID or reference (`OBS-1`), with its event, source fields, time, citations, provenance and Entity links.
     */
    #[Response(200, 'The Observation', type: 'ObservationData')]
    #[Response(403, 'Needs observation.read on the Incident')]
    #[Response(404, 'No such Observation on the Incident, or one citing Evidence the caller may not see')]
    #[RequiresCapability(Capability::ObservationRead)]
    public function show(Request $request, string $incident, string $observation): ObservationData
    {
        $visibility = ObservationVisibility::of($this->principal($request));
        $found = $visibility->scope(Observation::query())->with(ObservationData::RELATIONS)->where('observations.incident_id', $this->incident($request)->id)->whereIdOrReference($observation)->first();

        return ObservationData::forViewing($found ?? throw new NotFoundHttpException, $visibility, true, new SkewLookup);
    }

    /**
     * Submit one Observation: `{kind, summary?, event?, source_fields, occurred?, evidence, provenance, entities?}`. 201 with
     * the stored Observation (and any `warnings`), or 200 `duplicate` carrying the Observation already stored for the same
     * content, whatever the Idempotency-Key. 422 names every problem by JSON pointer, with the OCSF attribute for event problems.
     */
    #[Response(201, 'Stored', type: 'ObservationResult')]
    #[Response(200, 'The same content was already stored', type: 'ObservationResult')]
    #[Response(403, 'Needs observation.submit on the Incident')]
    #[Response(422, 'The Observation is invalid: errors maps JSON pointers to messages')]
    #[RequiresCapability(Capability::ObservationSubmit)]
    public function store(Request $request, string $incident): JsonResponse
    {
        $result = $this->submit($request, $this->body($request), 0, $this->incident($request), ObservationVisibility::of($this->principal($request)), new SkewLookup);
        if ($result->status === SubmitStatus::Error) {
            throw new ApiException(422, 'validation.failed', 'The Observation is invalid: see errors.', $result->errors);
        }

        return response()->json($result, $result->status === SubmitStatus::Created ? 201 : 200);
    }

    /**
     * Submit up to 500 Observations as `{items: [...]}`, each on its own: `created`, `duplicate` (already stored; carries the
     * existing Observation) or `error` (JSON pointers relative to the item). The HTTP status is 200 whatever the items'
     * outcomes, so re-sending a whole batch after a failure adds nothing twice.
     */
    #[Response(200, 'A result per item, in order', type: 'BulkObservationResponse')]
    #[Response(403, 'Needs observation.submit on the Incident')]
    #[Response(422, 'items is missing, empty or over 500')]
    #[RequiresCapability(Capability::ObservationSubmit)]
    public function bulk(Request $request, string $incident): JsonResponse
    {
        $body = $this->body($request);
        $items = $body->items ?? null;
        if (! is_array($items) || $items === [] || count($items) > self::MAX_BULK) {
            throw new ApiException(422, 'validation.failed', 'Send 1 to '.self::MAX_BULK.' items.', ['/items' => ['Send 1 to '.self::MAX_BULK.' Observations as a list.']]);
        }

        $on = $this->incident($request);
        $visibility = ObservationVisibility::of($this->principal($request));
        $skew = new SkewLookup;
        $results = [];
        foreach (array_values($items) as $index => $item) {
            $results[] = $this->submit($request, $item, $index, $on, $visibility, $skew);
        }
        $count = static fn (SubmitStatus $status): int => count(array_filter($results, static fn (ObservationResult $r): bool => $r->status === $status));

        return response()->json(new BulkObservationResponse($results, $count(SubmitStatus::Created), $count(SubmitStatus::Duplicate), $count(SubmitStatus::Error)));
    }

    private function submit(Request $request, mixed $item, int $index, Incident $incident, ObservationVisibility $visibility, SkewLookup $skew): ObservationResult
    {
        $parsed = $this->parser->parse($item, $incident, $visibility->evidenceFor($incident));
        if ($parsed->submission === null) {
            return new ObservationResult($index, SubmitStatus::Error, null, [], $parsed->errors);
        }

        [$status, $observation] = $this->observations->submit($parsed->submission, RevisionContext::forRequest($request, null));

        return new ObservationResult(
            $index,
            $status,
            ObservationData::forViewing($observation->load(ObservationData::RELATIONS), $visibility, false, $skew),
            array_map(static fn (OcsfIssue $w): ObservationIssueData => new ObservationIssueData('/event'.$w->pointer, $w->text()), $parsed->submission->warnings),
            [],
        );
    }

    /** The request body decoded with objects, so an empty `{}` in an OCSF event is not mistaken for a list. */
    private function body(Request $request): stdClass
    {
        try {
            $body = json_decode($request->getContent(), false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new ApiException(422, 'validation.failed', 'The body is not valid JSON.');
        }

        return $body instanceof stdClass ? $body : throw new ApiException(422, 'validation.failed', 'The body must be a JSON object.');
    }
}
