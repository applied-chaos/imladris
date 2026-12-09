<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\EvidenceItemData;
use App\Data\EvidencePage;
use App\Data\EvidenceUploadData;
use App\Data\UploadPlanData;
use App\Evidence\EvidenceItem;
use App\Evidence\Intake;
use App\Http\Access\RequiresCapability;
use App\Http\Api\CursorPage;
use App\Http\Requests\RegisterEvidenceRequest;
use App\Http\Requests\RegisterEvidenceUriRequest;
use App\Incidents\Capability;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class EvidenceController extends Controller
{
    public function __construct(private readonly Intake $intake) {}

    /**
     * The Incident's Evidence Items, ordered by reference.
     */
    #[Response(200, 'A page of Evidence Items', type: 'EvidencePage')]
    #[Response(403, 'Needs evidence.read on the Incident')]
    #[RequiresCapability(Capability::EvidenceRead)]
    public function index(Request $request, string $incident): EvidencePage
    {
        $page = CursorPage::of(
            EvidenceItem::query()->where('incident_id', $this->incident($request)->id)->with(['incident', 'registrar', 'object'])->orderBy('reference_number'),
            $request,
            fn (EvidenceItem $item): EvidenceItemData => $this->data($item),
        );

        return new EvidencePage($page['data'], $page['next_cursor']);
    }

    /**
     * One Evidence Item by UUID or reference (`EVD-1`): provenance, claim, integrity and the Items sharing its bytes.
     */
    #[Response(200, 'The Evidence Item', type: 'EvidenceItemData')]
    #[Response(403, 'Needs evidence.read on the Incident')]
    #[Response(404, 'No such Evidence Item on the Incident')]
    #[RequiresCapability(Capability::EvidenceRead)]
    public function show(Request $request, string $incident, string $evidence): EvidenceItemData
    {
        return $this->data($this->item($request, $evidence));
    }

    /**
     * Register an Evidence Item for bytes you will upload: its provenance and the SHA-256 and size you claim. The reply
     * holds presigned multipart URLs to staging; PUT each part there, then call `complete`. The server proves the claim.
     */
    #[Response(201, 'The Evidence Item and its upload plan', type: 'EvidenceUploadData')]
    #[Response(403, 'Needs evidence.register on the Incident')]
    #[RequiresCapability(Capability::EvidenceRegister)]
    public function store(RegisterEvidenceRequest $request, string $incident): JsonResponse
    {
        $item = $this->intake->registerUpload($this->incident($request), $this->principal($request), $request->provenance());

        $plan = $this->intake->plan($item);

        return response()->json(new EvidenceUploadData($this->data($this->fresh($item)), $plan), 201);
    }

    /**
     * Register an object already in S3 (`s3://bucket/key`, a bucket the deployment allows). It is copied, verified against
     * your claim and stored like an upload; poll the Item until `stored` or `failed`.
     */
    #[Response(201, 'The Evidence Item, verifying', type: 'EvidenceItemData')]
    #[Response(403, 'Needs evidence.register on the Incident')]
    #[Response(422, 'The URI is malformed, not in an allowed bucket, or names no object')]
    #[RequiresCapability(Capability::EvidenceRegister)]
    public function storeByUri(RegisterEvidenceUriRequest $request, string $incident): JsonResponse
    {
        $item = $this->intake->registerUri($this->incident($request), $this->principal($request), $request->provenance(), $request->source());

        return response()->json($this->data($this->fresh($item)), 201);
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
        return $this->intake->plan($this->item($request, $evidence));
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
        return response()->json($this->data($this->fresh($this->intake->complete($this->item($request, $evidence)))));
    }

    private function item(Request $request, string $evidence): EvidenceItem
    {
        return EvidenceItem::query()
            ->where('incident_id', $this->incident($request)->id)
            ->whereIdOrReference($evidence)
            ->first() ?? throw new NotFoundHttpException;
    }

    private function fresh(EvidenceItem $item): EvidenceItem
    {
        return $item->refresh()->load(['incident', 'registrar', 'object']);
    }

    private function data(EvidenceItem $item): EvidenceItemData
    {
        $shared = $item->evidence_object_id === null ? [] : array_values(array_map(
            static fn (EvidenceItem $other): string => $other->reference,
            EvidenceItem::query()
                ->where('incident_id', $item->incident_id)
                ->where('evidence_object_id', $item->evidence_object_id)
                ->whereKeyNot($item->id)
                ->orderBy('reference_number')
                ->get()
                ->all(),
        ));

        return EvidenceItemData::fromItem($item->loadMissing(['incident', 'registrar', 'object']), $shared);
    }
}
