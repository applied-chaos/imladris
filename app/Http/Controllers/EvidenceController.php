<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\CustodyEntryData;
use App\Data\EvidenceData;
use App\Data\PreviewData;
use App\Data\VerificationData;
use App\Evidence\Custody;
use App\Evidence\CustodyAction;
use App\Evidence\Evidence;
use App\Evidence\EvidenceStatus;
use App\Evidence\StoredContent;
use App\Evidence\StoreEvidence;
use App\Evidence\UploadPath;
use App\Evidence\VerifyContent;
use App\Http\Requests\RecordCustodyRequest;
use App\Http\Requests\UploadEvidenceRequest;
use App\Jobs\RecheckEvidence;
use App\Incidents\Incident;
use App\Incidents\IncidentAccess;
use App\Incidents\Role;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class EvidenceController extends Controller
{
    private const MAX_PREVIEW_BYTES = 50 * 1024 * 1024;

    /**
     * An Incident's Evidence, newest first.
     *
     * @return list<EvidenceData>
     */
    #[Response(200, 'Evidence in descending code order', type: 'list<EvidenceData>')]
    public function index(Request $request, string $code): array
    {
        $access = IncidentAccess::require($this->principal($request), $code, Role::Viewer);

        return array_values(Evidence::query()->where('incident_id', $access->incident->id)
            ->with(['collector', 'supersedes', 'supersededBy'])
            ->orderByDesc('created_at')->orderByDesc('code')->get()
            ->map(EvidenceData::fromEvidence(...))->all());
    }

    /**
     * Upload a file through the app. It is hashed here and registered at once; larger files use the multipart path.
     */
    #[Response(201, 'The registered Evidence', type: 'EvidenceData')]
    public function store(UploadEvidenceRequest $request, string $code, StoreEvidence $store): JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Analyst);
        $file = $request->file('file');
        assert($file instanceof UploadedFile);

        $evidence = $store->inline(
            $access->incident,
            $principal,
            $request->meta(),
            $file,
            $request->filled('sha256') ? $request->string('sha256')->toString() : null,
        );

        return response()->json(EvidenceData::fromEvidence($evidence), 201);
    }

    #[Response(200, 'The Evidence', type: 'EvidenceData')]
    public function show(Request $request, string $code, string $evidence): EvidenceData
    {
        $access = IncidentAccess::require($this->principal($request), $code, Role::Viewer);

        return EvidenceData::fromEvidence($this->find($access->incident, $evidence));
    }

    /**
     * The Chain of Custody, oldest first. Append-only.
     *
     * @return list<CustodyEntryData>
     */
    #[Response(200, 'Custody entries', type: 'list<CustodyEntryData>')]
    public function custody(Request $request, string $code, string $evidence): array
    {
        $access = IncidentAccess::require($this->principal($request), $code, Role::Viewer);
        $item = $this->find($access->incident, $evidence);
        $number = 0;

        return array_values($item->custody()->with('by')->get()
            ->map(static function ($entry) use (&$number): CustodyEntryData {
                return CustodyEntryData::fromEntry($entry, ++$number);
            })->all());
    }

    /**
     * Record that the item was transferred or exported. Returns the Chain of Custody.
     *
     * @return JsonResponse
     */
    #[Response(201, 'The Chain of Custody including the new entry', type: 'list<CustodyEntryData>')]
    public function recordCustody(RecordCustodyRequest $request, string $code, string $evidence): JsonResponse
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Analyst);
        $item = $this->registered($access->incident, $evidence);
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
    public function preview(Request $request, string $code, string $evidence): PreviewData
    {
        $principal = $this->principal($request);
        $access = IncidentAccess::require($principal, $code, Role::Viewer);
        $window = $request->validate([
            'start' => ['sometimes', 'integer', 'min:1'],
            'count' => ['sometimes', 'integer', 'min:1', 'max:1000'],
        ]);
        $start = (int) ($window['start'] ?? 1);
        $count = (int) ($window['count'] ?? 200);
        $item = $this->registered($access->incident, $evidence);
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

        if (UploadPath::forSize($item->size_bytes) === UploadPath::Multipart) {
            RecheckEvidence::dispatch($item->id, $principal->id);

            return response()->json(VerificationData::queued());
        }

        return response()->json(VerificationData::complete($verify->recheck($item, $principal)));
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
            ->with(['collector', 'supersedes', 'supersededBy'])->first()
            ?? throw new NotFoundHttpException('Evidence not found');
    }
}
