<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\EvidenceItemData;
use App\Data\EvidencePage;
use App\Data\EvidenceUploadData;
use App\Data\UploadPlanData;
use App\Evidence\EvidenceContent;
use App\Evidence\EvidenceItem;
use App\Evidence\EvidenceVisibility;
use App\Evidence\Intake;
use App\Evidence\Provenance;
use App\Evidence\Reference;
use App\Http\Access\RequiresCapability;
use App\Http\Api\ApiException;
use App\Http\Api\CursorPage;
use App\Http\Requests\RegisterEvidenceRequest;
use App\Http\Requests\RegisterEvidenceUriRequest;
use App\Incidents\Capability;
use App\Purges\Frozen;
use App\Revisions\RevisionContext;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class EvidenceController extends Controller
{
    public function __construct(private readonly Intake $intake, private readonly EvidenceContent $content) {}

    /**
     * The Incident's Evidence Items, ordered by reference. A Read-only stakeholder sees Derived Evidence only.
     */
    #[Response(200, 'A page of Evidence Items', type: 'EvidencePage')]
    #[Response(403, 'Needs evidence.read or evidence.read_derived on the Incident')]
    #[RequiresCapability(Capability::EvidenceReadDerived)]
    public function index(Request $request, string $incident): EvidencePage
    {
        $visibility = $this->visibility($request);
        $page = CursorPage::of(
            $visibility->scope(EvidenceItem::query())->where('incident_id', $this->incident($request)->id)->with(['incident', 'registrar', 'object', 'derivedFrom'])->orderBy('reference_number'),
            $request,
            fn (EvidenceItem $item): EvidenceItemData => EvidenceItemData::forViewing($item, $visibility),
        );

        return new EvidencePage($page['data'], $page['next_cursor']);
    }

    /**
     * One Evidence Item by UUID or reference (`EVD-1`): provenance, claim, integrity and the Items sharing its bytes.
     */
    #[Response(200, 'The Evidence Item', type: 'EvidenceItemData')]
    #[Response(403, 'Needs evidence.read or evidence.read_derived on the Incident')]
    #[Response(404, 'No such Evidence Item on the Incident, or an original hidden from a Read-only stakeholder')]
    #[RequiresCapability(Capability::EvidenceReadDerived)]
    public function show(Request $request, string $incident, string $evidence): EvidenceItemData
    {
        return $this->data($request, $this->item($request, $evidence));
    }

    /**
     * The bytes of one Evidence Reference inside a stored Item: `?bytes=0-99` (zero-based, inclusive) or `?lines=10-20`
     * (one-based, inclusive). A range past the end is clamped; the served range is in `X-Evidence-Reference`. Reading a
     * Restricted Item needs evidence.read_restricted and writes an access log row before any byte is returned.
     */
    #[Response(200, 'The raw bytes, as application/octet-stream')]
    #[Response(403, 'Needs evidence.read_derived on the Incident, and evidence.read_restricted for a Restricted Item')]
    #[Response(404, 'No such Evidence Item on the Incident, or an original hidden from a Read-only stakeholder')]
    #[Response(409, 'The Item has no verified bytes yet')]
    #[Response(410, 'The Item was purged')]
    #[Response(416, 'The range starts beyond the end of the evidence')]
    #[Response(422, 'No or malformed range, or one larger than the server allows')]
    #[RequiresCapability(Capability::EvidenceReadDerived)]
    public function content(Request $request, string $incident, string $evidence): HttpResponse
    {
        $item = $this->item($request, $evidence);
        $reference = $this->requestedReference($request);
        if (! $this->visibility($request)->canReadBytes($item)) {
            throw new ApiException(403, 'evidence.restricted', 'This Evidence Item is Restricted; reading its bytes needs evidence.read_restricted.');
        }

        $slice = $this->content->read($item, $reference, $this->principal($request));

        return response($slice->bytes, 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="'.$item->reference.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'X-Evidence-Reference' => (string) $slice->served,
            'X-Evidence-Total-Size' => (string) $slice->totalSize,
        ]);
    }

    /**
     * Register an Evidence Item for bytes you will upload: its provenance and the SHA-256 and size you claim. Set
     * `sensitivity: restricted` to limit who may read the bytes, or `derived_from` (a reference such as `EVD-1`) to register
     * Derived Evidence that keeps the link to its source; both are fixed at registration. The reply
     * holds presigned multipart URLs to staging; PUT each part there, then call `complete`. The server proves the claim.
     */
    #[Response(201, 'The Evidence Item and its upload plan', type: 'EvidenceUploadData')]
    #[Response(403, 'Needs evidence.register on the Incident, and read access to the source of Derived Evidence')]
    #[Response(422, 'The source of Derived Evidence is not an Item of this Incident')]
    #[RequiresCapability(Capability::EvidenceRegister)]
    public function store(RegisterEvidenceRequest $request, string $incident): JsonResponse
    {
        $provenance = $request->provenance();
        $item = $this->intake->registerUpload($this->incident($request), $this->principal($request), RevisionContext::forRequest($request, null)->agentRunId, $provenance, $this->derivationSource($request, $provenance));

        $plan = $this->intake->plan($item, $this->principal($request));

        return response()->json(new EvidenceUploadData($this->data($request, $this->fresh($item)), $plan), 201);
    }

    /**
     * Register an object already in S3 (`s3://bucket/key`, a bucket the deployment allows). It is copied, verified against
     * your claim and stored like an upload; poll the Item until `stored` or `failed`.
     */
    #[Response(201, 'The Evidence Item, verifying', type: 'EvidenceItemData')]
    #[Response(403, 'Needs evidence.register on the Incident, and read access to the source of Derived Evidence')]
    #[Response(422, 'The URI is malformed, not in an allowed bucket, names no object, or the source of Derived Evidence is not an Item of this Incident')]
    #[RequiresCapability(Capability::EvidenceRegister)]
    public function storeByUri(RegisterEvidenceUriRequest $request, string $incident): JsonResponse
    {
        $provenance = $request->provenance();
        $item = $this->intake->registerUri($this->incident($request), $this->principal($request), RevisionContext::forRequest($request, null)->agentRunId, $provenance, $request->source(), $this->derivationSource($request, $provenance));

        return response()->json($this->data($request, $this->fresh($item)), 201);
    }

    /**
     * The parts still to upload, with fresh presigned URLs: how an interrupted upload resumes.
     */
    #[Response(200, 'The remaining parts', type: 'UploadPlanData')]
    #[Response(403, 'Needs evidence.register on the Incident')]
    #[Response(409, 'The Item is not waiting for parts')]
    #[RequiresCapability(Capability::EvidenceRegister)]
    public function upload(Request $request, string $incident, string $evidence): UploadPlanData
    {
        return $this->intake->plan($this->item($request, $evidence), $this->principal($request));
    }

    /**
     * Close the upload once every part is stored, and queue verification. Repeating it is safe.
     */
    #[Response(200, 'The Evidence Item, verifying', type: 'EvidenceItemData')]
    #[Response(403, 'Needs evidence.register on the Incident')]
    #[Response(422, 'Parts are missing or the wrong size')]
    #[RequiresCapability(Capability::EvidenceRegister)]
    public function complete(Request $request, string $incident, string $evidence): JsonResponse
    {
        return response()->json($this->data($request, $this->fresh($this->intake->complete($this->item($request, $evidence), $this->principal($request)))));
    }

    private function item(Request $request, string $evidence): EvidenceItem
    {
        return $this->visibility($request)->scope(EvidenceItem::query())
            ->where('incident_id', $this->incident($request)->id)
            ->whereIdOrReference($evidence)
            ->first() ?? throw new NotFoundHttpException;
    }

    private function visibility(Request $request): EvidenceVisibility
    {
        return EvidenceVisibility::of($this->principal($request), $this->incident($request));
    }

    /** The Item Derived Evidence comes from: one the registrant can see and, as Derived Evidence is made from its bytes, read. */
    private function derivationSource(Request $request, Provenance $provenance): ?EvidenceItem
    {
        if ($provenance->derivedFrom === null) {
            return null;
        }
        $visibility = $this->visibility($request);
        $source = EvidenceItem::query()->where('incident_id', $this->incident($request)->id)->whereIdOrReference($provenance->derivedFrom)->first();
        if ($source === null || ! $visibility->canSee($source)) {
            throw new ApiException(422, 'evidence.derived_from_unknown', 'No such Evidence Item on this Incident.', ['derived_from' => ['No such Evidence Item on this Incident.']]);
        }
        if (! $visibility->canReadBytes($source)) {
            throw new ApiException(403, 'evidence.restricted', 'The source is Restricted; deriving from it needs evidence.read_restricted.');
        }
        if (Frozen::evidenceItem($source)) {
            throw new ApiException(410, 'evidence.purged', "{$source->reference} is purged or being purged.");
        }

        return $source;
    }

    private function requestedReference(Request $request): Reference
    {
        $request->validate(['bytes' => ['sometimes', 'string', 'regex:/^\d+-\d+$/'], 'lines' => ['sometimes', 'string', 'regex:/^\d+-\d+$/']]);
        $kind = match (true) {
            $request->has('bytes') && ! $request->has('lines') => 'bytes',
            $request->has('lines') && ! $request->has('bytes') => 'lines',
            default => null,
        };
        $reference = $kind === null ? null : Reference::parse($kind.':'.$request->string($kind)->toString());

        return $reference ?? throw new ApiException(422, 'evidence.range_invalid', 'Give exactly one range: ?bytes=first-last (zero-based) or ?lines=first-last (from 1), first no greater than last.', ['range' => ['Give exactly one of bytes or lines, as first-last.']]);
    }

    private function fresh(EvidenceItem $item): EvidenceItem
    {
        return $item->refresh()->load(['incident', 'registrar', 'object', 'derivedFrom']);
    }

    private function data(Request $request, EvidenceItem $item): EvidenceItemData
    {
        return EvidenceItemData::forViewing($item, $this->visibility($request));
    }
}
