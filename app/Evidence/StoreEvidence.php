<?php

declare(strict_types=1);

namespace App\Evidence;

use App\Incidents\Incident;
use App\Incidents\IncidentMember;
use App\Models\Principal;
use App\Models\PrincipalKind;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Creates Evidence rows: registered at once for inline uploads, pending for direct-to-S3 ones. */
final class StoreEvidence
{
    public function __construct(private readonly Restriction $restriction) {}

    public function inline(Incident $incident, Principal $uploader, EvidenceMeta $meta, UploadedFile $file, ?string $declaredSha256, ?Evidence $redactedFrom = null): Evidence
    {
        $path = $file->getRealPath();
        $sha256 = $path === false ? false : hash_file('sha256', $path);
        $size = $file->getSize();
        if ($path === false || $sha256 === false || $size === false) {
            throw ValidationException::withMessages(['file' => 'The upload could not be read.']);
        }
        if ($size > UploadPath::threshold()) {
            throw ValidationException::withMessages(['file' => 'Too large for an inline upload; use the multipart path (see /api/evidence/upload-policy).']);
        }
        if ($declaredSha256 !== null && strtolower($declaredSha256) !== $sha256) {
            throw ValidationException::withMessages(['sha256' => 'sha256 does not match the uploaded bytes.']);
        }

        if ($redactedFrom !== null && $sha256 === $redactedFrom->sha256) {
            throw ValidationException::withMessages(['file' => 'The redacted copy is identical to the original.']);
        }

        return DB::transaction(function () use ($incident, $uploader, $meta, $file, $path, $sha256, $size, $redactedFrom): Evidence {
            $evidence = $this->create($incident, $uploader, $meta, [
                'redacted_from_id' => $redactedFrom?->id,
                'filename' => $this->cleanFilename($file->getClientOriginalName()),
                'sha256' => $sha256,
                'size_bytes' => $size,
                'status' => EvidenceStatus::Registered,
            ]);
            $stream = fopen($path, 'rb');
            assert($stream !== false);
            try {
                Storage::disk(self::disk())->writeStream($evidence->storage_key, $stream);
            } finally {
                fclose($stream);
            }
            Custody::record($evidence, $uploader, CustodyAction::Collected, $this->collectedDetail($evidence, $uploader), true);
            if ($redactedFrom !== null) {
                Custody::record($redactedFrom, $uploader, CustodyAction::RedactionCreated, "Produced {$evidence->code}.");
            }

            return $evidence;
        });
    }

    public function pending(Incident $incident, Principal $uploader, EvidenceMeta $meta, string $sha256, int $size, ?string $filename): Evidence
    {
        return DB::transaction(fn (): Evidence => $this->create($incident, $uploader, $meta, [
            'filename' => $filename === null ? null : $this->cleanFilename($filename),
            'sha256' => strtolower($sha256),
            'size_bytes' => $size,
            'status' => EvidenceStatus::Pending,
        ]));
    }

    public static function disk(): string
    {
        $disk = config('evidence.disk');
        assert(is_string($disk));

        return $disk;
    }

    public function collectedDetail(Evidence $evidence, Principal $uploader): string
    {
        $by = $evidence->collected_by === $uploader->id ? '' : " by {$evidence->collector->username}";

        return "Collected{$by} from {$evidence->source_system}.".($evidence->custody_note === null ? '' : " {$evidence->custody_note}");
    }

    /** @param array<string, mixed> $content */
    private function create(Incident $incident, Principal $uploader, EvidenceMeta $meta, array $content): Evidence
    {
        // Locking the Incident serialises code allocation, so codes stay gap-free and roll back with the transaction.
        Incident::query()->whereKey($incident->id)->lockForUpdate()->firstOrFail();
        $last = DB::table('evidence')->where('incident_id', $incident->id)->selectRaw('coalesce(max(substr(code, 4)::int), 0) as n')->value('n');
        $id = (string) Str::uuid();

        $evidence = Evidence::query()->create([
            ...$content,
            'id' => $id,
            'incident_id' => $incident->id,
            'code' => sprintf('EV-%03d', (is_numeric($last) ? (int) $last : 0) + 1),
            'title' => $meta->title,
            'type' => $meta->type,
            'description' => $meta->description,
            'storage_key' => "evidence/{$id}",
            'source_system' => $meta->sourceSystem,
            'collection_method' => $meta->collectionMethod,
            'collected_at' => $meta->collectedAt,
            'custody_note' => $meta->custodyNote,
            'collected_by' => $this->collector($incident, $uploader, $meta->collectedBy)->id,
            'supersedes_id' => $this->supersedes($incident, $uploader, $meta->supersedes)?->id,
            'author_id' => $uploader->id,
        ])->refresh();

        if ($meta->restrictedTo !== []) {
            $this->restriction->nameAtCreation($incident, $evidence, $uploader, $evidence->collector, $meta->restrictedTo);
        }

        return $evidence;
    }

    private function collector(Incident $incident, Principal $uploader, ?string $username): Principal
    {
        if ($username === null || $username === $uploader->username) {
            return $uploader;
        }
        $principal = Principal::query()->where('username', $username)->where('kind', PrincipalKind::Human)->first();
        $member = $principal !== null && IncidentMember::query()->where('incident_id', $incident->id)->where('principal_id', $principal->id)->exists();
        if ($principal === null || ! $member) {
            throw ValidationException::withMessages(['collected_by' => "{$username} is not a member of this Incident."]);
        }

        return $principal;
    }

    private function supersedes(Incident $incident, Principal $uploader, ?string $code): ?Evidence
    {
        if ($code === null) {
            return null;
        }
        $older = Evidence::query()->where('incident_id', $incident->id)->where('code', $code)->first();
        if ($older === null) {
            throw ValidationException::withMessages(['supersedes' => "{$code} is not Evidence in this Incident."]);
        }
        EvidenceAccess::requireRead($older, $uploader);

        return $older;
    }

    private function cleanFilename(string $raw): ?string
    {
        $name = trim(basename(str_replace('\\', '/', $raw)));

        return $name === '' ? null : mb_substr($name, 0, 255);
    }
}
