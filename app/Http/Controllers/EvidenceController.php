<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\CustodyEntryData;
use App\Data\EvidenceCitedByData;
use App\Data\EvidenceData;
use App\Data\PreviewData;
use App\Data\RestrictedEvidenceData;
use App\Data\VerificationData;
use App\Evidence\CitedBy;
use App\Evidence\Custody;
use App\Evidence\CustodyAction;
use App\Evidence\Evidence;
use App\Evidence\EvidenceAccess;
use App\Evidence\EvidenceStatus;
use App\Evidence\EvidenceViews;
use App\Evidence\Restriction;
use App\Evidence\StoredContent;
use App\Evidence\StoreEvidence;
use App\Evidence\UploadPath;
use App\Evidence\VerifyContent;
use App\Filters\FilterException;
use App\Http\Access\RequiresRole;
use App\Http\Requests\EvidenceListRequest;
use App\Http\Requests\EvidencePreviewRequest;
use App\Http\Requests\RecordCustodyRequest;
use App\Http\Requests\RedactEvidenceRequest;
use App\Http\Requests\RestrictEvidenceRequest;
use App\Http\Requests\UploadEvidenceRequest;
use App\Incidents\Incident;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use App\Jobs\RecheckEvidence;
use App\Models\Principal;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class EvidenceController extends Controller
{
    private const MAX_PREVIEW_BYTES = 50 * 1024 * 1024;

    /**
     * An Incident's Evidence, newest first. `filter` takes the shared `field:value` grammar (status, type, author = collector,
     * restricted, tlp, pap, created, updated, tag, highlighted; `-` negates; bare words match code, hash, title, description
     * and filename). Restricted items the caller is not named on match only on code, hash, `restricted`, markings and dates.
     *
     * @return list<EvidenceData|RestrictedEvidenceData>
     */
    #[Response(200, 'Evidence in descending code order; items the caller is not named on are hash-only', type: 'list<EvidenceData|RestrictedEvidenceData>')]
    public function index(EvidenceListRequest $request, string $code): array
    {
        $access = IncidentAccess::require($this->principal($request), $code, Role::Viewer);

        try {
            return EvidenceViews::list($access->incident, $this->principal($request), $access->role, $request->string('filter')->toString());
        } catch (FilterException $e) {
            throw $e->toValidation();
        }
    }

    /**
     * Upload a file through the app. It is hashed here and registered at once; larger files use the multipart path.
     */
    #[Response(201, 'The registered Evidence', type: 'EvidenceData')]
    #[RequiresRole(Role::Analyst)]
    public function store(UploadEvidenceRequest $request, string $code, StoreEvidence $store): JsonResponse
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $file = $request->file('file');
        assert($file instanceof UploadedFile);

        $evidence = $store->inline(
            $access->incident,
            $principal,
            $request->meta(),
            $file,
            $request->filled('sha256') ? $request->string('sha256')->toString() : null,
        );

        return response()->json($this->view($access->incident, $principal, $access->role, $evidence), 201);
    }

    #[Response(200, 'The Evidence, or its hash-only stub when the caller is not named on a Restricted item', type: 'EvidenceData|RestrictedEvidenceData')]
    public function show(Request $request, string $code, string $evidence): EvidenceData|RestrictedEvidenceData
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Viewer);

        return $this->view($access->incident, $principal, $access->role, $this->find($access->incident, $evidence));
    }

    /**
     * Restrict the content to exactly these named members (Lead only), replacing any earlier list. A Lead who is not
     * named may add themselves; every change is a `restriction_changed` custody entry all members see, without names.
     */
    #[Response(200, 'The Evidence as the caller now sees it', type: 'EvidenceData|RestrictedEvidenceData')]
    #[RequiresRole(Role::Lead, human: true)]
    public function restrict(RestrictEvidenceRequest $request, string $code, string $evidence, Restriction $restriction): EvidenceData|RestrictedEvidenceData
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $item = $this->find($access->incident, $evidence);
        $restriction->replace($access->incident, $item, $principal, $request->namedMembers());

        return $this->view($access->incident, $principal, $access->role, $item);
    }

    /**
     * Make the content visible to every member again (Lead only). Recorded in the Chain of Custody.
     */
    #[Response(200, 'The Evidence as the caller now sees it', type: 'EvidenceData|RestrictedEvidenceData')]
    public function lift(Request $request, string $code, string $evidence, Restriction $restriction): EvidenceData|RestrictedEvidenceData
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::requireHuman($principal, $code, Role::Lead);
        $item = $this->find($access->incident, $evidence);
        $restriction->lift($access->incident, $item, $principal);

        return $this->view($access->incident, $principal, $access->role, $item);
    }

    /**
     * Upload a copy with sensitive content removed as a new item linked `redacted_from`. The original is not changed;
     * its Chain of Custody gains `redaction_created`. Needs access to the original's content.
     */
    #[Response(201, 'The new Evidence', type: 'EvidenceData')]
    #[RequiresRole(Role::Analyst)]
    public function redact(RedactEvidenceRequest $request, string $code, string $evidence, StoreEvidence $store): JsonResponse
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $original = $this->registered($access->incident, $evidence);
        EvidenceAccess::requireRead($original, $principal);
        $file = $request->file('file');
        assert($file instanceof UploadedFile);

        $copy = $store->inline($access->incident, $principal, $request->meta(), $file, null, $original);

        return response()->json($this->view($access->incident, $principal, $access->role, $copy), 201);
    }

    /**
     * The Chain of Custody, oldest first. Append-only.
     *
     * @return list<CustodyEntryData>
     */
    #[Response(200, 'Custody entries', type: 'list<CustodyEntryData>')]
    public function custody(Request $request, string $code, string $evidence): array
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Viewer);

        return EvidenceViews::custody($this->find($access->incident, $evidence), $principal);
    }

    /**
     * The live claims that cite this item (code, kind, stance, Review State). Same access as reading the content: Restricted Evidence answers 403 to members who are not named.
     */
    #[Response(200, 'Claims citing the item', type: 'EvidenceCitedByData')]
    #[RequiresRole(Role::Viewer)]
    public function citedBy(Request $request, string $code, string $evidence, CitedBy $citedBy): EvidenceCitedByData
    {
        $item = $this->find($this->access($request)->incident, $evidence);
        EvidenceAccess::requireRead($item, $this->principal($request));

        return $citedBy->for($item);
    }

    /**
     * Record that the item was transferred or exported. Returns the Chain of Custody.
     */
    #[Response(201, 'The Chain of Custody including the new entry', type: 'list<CustodyEntryData>')]
    #[RequiresRole(Role::Analyst)]
    public function recordCustody(RecordCustodyRequest $request, string $code, string $evidence): JsonResponse
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $item = $this->registered($access->incident, $evidence);
        EvidenceAccess::requireRead($item, $principal);
        $sha256 = $request->filled('sha256') ? strtolower($request->string('sha256')->toString()) : null;
        if ($sha256 !== null && $sha256 !== $item->sha256) {
            throw ValidationException::withMessages(['sha256' => 'sha256 does not match this Evidence; nothing recorded.']);
        }
        Custody::record($item, $principal, CustodyAction::from($request->string('action')->toString()), $request->string('detail')->toString(), $sha256 !== null);

        return response()->json($this->custody($request, $code, $evidence), 201);
    }

    /**
     * Download the original bytes. Appends an `accessed` entry to the Chain of Custody.
     */
    #[Response(200, 'The bytes', type: 'string')]
    public function content(Request $request, string $code, string $evidence): StreamedResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Viewer);
        $item = $this->registered($access->incident, $evidence);
        EvidenceAccess::requireRead($item, $principal);
        $stream = StoredContent::stream($item);
        Custody::record($item, $principal, CustodyAction::Accessed, 'Downloaded the content.');

        $filename = $item->filename ?? "{$item->code}.bin";
        $ascii = preg_replace('/[^\x20-\x7e]|["\\\\]/', '_', $filename);

        return response()->streamDownload(static function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, "{$item->code}-{$ascii}", [
            'Content-Type' => 'application/octet-stream',
            'Content-Length' => (string) $item->size_bytes,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Text lines of the content. Appends an `accessed` entry to the Chain of Custody.
     */
    #[Response(200, 'A window of lines', type: 'PreviewData')]
    #[RequiresRole(Role::Viewer)]
    public function preview(EvidencePreviewRequest $request, string $code, string $evidence): PreviewData
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $start = $request->integer('start', 1);
        $count = $request->integer('count', 200);
        $item = $this->registered($access->incident, $evidence);
        EvidenceAccess::requireRead($item, $principal);
        if ($item->size_bytes > self::MAX_PREVIEW_BYTES) {
            abort(413, 'Too large to preview; download it instead');
        }

        $stream = StoredContent::stream($item);
        try {
            if (str_contains((string) fread($stream, 8192), "\0")) {
                abort(415, 'Binary content has no text preview; download it instead');
            }
            rewind($stream);
            $lines = [];
            $total = 0;
            while (($line = fgets($stream)) !== false) {
                $total++;
                if ($total >= $start && $total < $start + $count) {
                    $lines[] = mb_scrub(rtrim($line, "\r\n"));
                }
            }
        } finally {
            fclose($stream);
        }
        Custody::record($item, $principal, CustodyAction::Accessed, 'Opened content preview.');

        return new PreviewData($item->filename, $start, $lines, $total);
    }

    /**
     * Re-hash the stored bytes. Up to the upload threshold the answer is immediate; larger items are queued
     * and the outcome appears in the Chain of Custody.
     */
    #[Response(200, 'The result, or `queued` for a large item', type: 'VerificationData')]
    public function verify(Request $request, string $code, string $evidence, VerifyContent $verify): JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Viewer);
        $item = $this->registered($access->incident, $evidence);
        EvidenceAccess::requireRead($item, $principal);

        if (UploadPath::forSize($item->size_bytes) === UploadPath::Multipart) {
            RecheckEvidence::dispatch($item->id, $principal->id);

            return response()->json(VerificationData::queued());
        }

        return response()->json(VerificationData::complete($verify->recheck($item, $principal)));
    }

    private function view(Incident $incident, Principal $principal, Role $role, Evidence $item): EvidenceData|RestrictedEvidenceData
    {
        return EvidenceViews::for($incident, $principal, $role, [$item->refresh()->load(EvidenceViews::RELATIONS)])[0];
    }

    private function registered(Incident $incident, string $code): Evidence
    {
        $item = $this->find($incident, $code);
        if ($item->status !== EvidenceStatus::Registered) {
            throw new ConflictHttpException("{$item->code} is {$item->status->value}; its content cannot be read yet.");
        }

        return $item;
    }

    private function find(Incident $incident, string $code): Evidence
    {
        return Evidence::query()->where('incident_id', $incident->id)->where('code', $code)
            ->with(EvidenceViews::RELATIONS)->first()
            ?? throw new NotFoundHttpException('Evidence not found');
    }
}
