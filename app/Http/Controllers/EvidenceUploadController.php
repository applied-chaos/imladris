<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\EvidenceData;
use App\Data\MultipartUploadData;
use App\Evidence\Evidence;
use App\Evidence\EvidenceStatus;
use App\Evidence\MultipartUploads;
use App\Evidence\StoreEvidence;
use App\Evidence\UploadPath;
use App\Http\Requests\BeginUploadRequest;
use App\Http\Requests\CompleteUploadRequest;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Jobs\SettleEvidenceUpload;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** The direct-to-S3 path for files above the inline threshold (ADR 0017). */
final class EvidenceUploadController extends Controller
{
    /**
     * Start a presigned multipart upload. The Evidence is `pending` and cannot be cited until `complete` has been
     * called and a background job has verified the SHA-256 you declare here.
     */
    #[Response(201, 'The pending Evidence and where to PUT each part', type: 'MultipartUploadData')]
    public function begin(BeginUploadRequest $request, string $code, StoreEvidence $store, MultipartUploads $uploads): JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Analyst);
        $size = $request->integer('size_bytes');
        if (UploadPath::forSize($size) === UploadPath::Inline) {
            throw ValidationException::withMessages(['size_bytes' => 'Small enough for an inline upload; POST the file to the evidence collection instead.']);
        }
        $partBytes = max($this->configuredPartBytes(), (int) ceil($size / 10_000));

        $data = DB::transaction(function () use ($store, $uploads, $access, $principal, $request, $size, $partBytes): MultipartUploadData {
            $evidence = $store->pending(
                $access->incident,
                $principal,
                $request->meta(),
                $request->string('sha256')->toString(),
                $size,
                $request->filled('filename') ? $request->string('filename')->toString() : null,
            );
            $upload = $uploads->begin($evidence->storage_key, $size, $partBytes);
            $evidence->forceFill(['multipart_upload_id' => $upload->uploadId])->save();

            return new MultipartUploadData(EvidenceData::fromEvidence($evidence->refresh()), $upload->uploadId, $upload->partBytes, $upload->parts);
        });

        return response()->json($data, 201);
    }

    /**
     * Tell the server every part is uploaded. Verification runs as a background job, so the Evidence is
     * normally still `pending` in the answer. Repeating the call is harmless.
     */
    #[Response(202, 'Completion accepted; verification is queued', type: 'EvidenceData')]
    #[Response(200, 'Already registered', type: 'EvidenceData')]
    public function complete(CompleteUploadRequest $request, string $code, string $evidence, MultipartUploads $uploads): JsonResponse
    {
        $access = IncidentAccess::require($this->principal($request), $code, Role::Analyst);
        $item = Evidence::query()->where('incident_id', $access->incident->id)->where('code', $evidence)->first()
            ?? throw new NotFoundHttpException('Evidence not found');

        if ($item->status === EvidenceStatus::Registered) {
            return response()->json(EvidenceData::fromEvidence($item));
        }
        if ($item->status === EvidenceStatus::Failed || $item->multipart_upload_id === null) {
            throw new ConflictHttpException("{$item->code} is {$item->status->value}; it has no upload to complete.");
        }

        $uploads->complete($item->storage_key, $item->multipart_upload_id, $request->completedParts());
        SettleEvidenceUpload::dispatch($item->id);

        return response()->json(EvidenceData::fromEvidence($item->refresh()), 202);
    }

    private function configuredPartBytes(): int
    {
        $bytes = config('evidence.multipart.part_bytes');
        assert(is_int($bytes));

        return $bytes;
    }
}
