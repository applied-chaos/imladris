<?php

declare(strict_types=1);

namespace App\Evidence;

use App\Data\UploadPartData;
use App\Data\UploadPlanData;
use App\Http\Api\ApiException;
use App\Incidents\Incident;
use App\Models\Principal;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/** Registration, resumable upload and completion of Evidence Items (ADR 0042); the bytes never pass through PHP. */
final readonly class Intake
{
    private const int MAX_PARTS = 10_000;

    public function __construct(private ObjectStore $store) {}

    public function registerUpload(Incident $incident, Principal $by, ?string $agentRunId, Provenance $provenance, ?EvidenceItem $derivedFrom = null): EvidenceItem
    {
        $id = (string) Str::uuid7();
        $partSize = $this->partSize($provenance->size);
        $uploadId = $this->store->initiateMultipart("staging/{$id}");

        try {
            return $this->create($incident, $by, $provenance, $derivedFrom, [
                'agent_run_id' => $agentRunId,
                'id' => $id,
                'state' => EvidenceState::Registered,
                'upload_id' => $uploadId,
                'part_size' => $partSize,
            ]);
        } catch (Throwable $e) {
            // A crash before this line leaves the upload open; `evidence:expire-uploads` aborts those.
            $this->store->abortMultipart("staging/{$id}", $uploadId);
            throw $e;
        }
    }

    public function registerUri(Incident $incident, Principal $by, ?string $agentRunId, Provenance $provenance, ImportSource $source, ?EvidenceItem $derivedFrom = null): EvidenceItem
    {
        if (! in_array($source->bucket, config()->array('evidence.import_buckets'), true)
            || ($source->bucket === $this->store->bucket() && Keys::isReserved($source->key))) {
            throw new ApiException(422, 'evidence.uri_not_allowed', 'That bucket or key may not be registered by URI.', ['uri' => ['That bucket or key may not be registered by URI.']]);
        }
        if ($this->store->size($source->key, $source->bucket) === null) {
            throw new ApiException(422, 'evidence.source_missing', 'No object exists at that URI.', ['uri' => ['No object exists at that URI.']]);
        }

        $item = $this->create($incident, $by, $provenance, $derivedFrom, ['state' => EvidenceState::Verifying, 'source_uri' => $source->uri(), 'agent_run_id' => $agentRunId]);
        VerifyEvidence::dispatch($item->id);

        return $item;
    }

    /** Fresh URLs for the parts the store does not hold yet, so an interrupted upload carries on where it stopped. */
    public function plan(EvidenceItem $item, Principal $by): UploadPlanData
    {
        if (! in_array($item->state, [EvidenceState::Registered, EvidenceState::Uploading], true) || $item->upload_id === null) {
            throw new ApiException(409, 'evidence.not_uploading', 'This Evidence Item is not waiting for upload parts.');
        }
        $held = $this->heldParts($item);
        if ($held === null) {
            throw new ApiException(409, 'evidence.upload_closed', 'The upload has already been completed.');
        }

        $expires = Date::now()->addMinutes(config()->integer('evidence.upload_url_minutes'));
        $missing = array_values(array_diff(range(1, $item->partCount()), array_keys($held)));
        $item->state === EvidenceState::Registered && $item->advance(['state' => EvidenceState::Uploading], $by);

        return new UploadPlanData(
            $item->part_size ?? 0,
            $item->partCount(),
            $expires->toIso8601String(),
            count($held),
            array_map(fn (int $number): UploadPartData => new UploadPartData(
                $number,
                $item->expectedPartSize($number),
                $this->store->presignPart(Keys::staging($item), (string) $item->upload_id, $number, $expires),
            ), $missing),
        );
    }

    /** Close the multipart upload and queue verification. Calling it again re-queues a stalled verification. */
    public function complete(EvidenceItem $item, Principal $by): EvidenceItem
    {
        if ($item->state === EvidenceState::Verifying) {
            VerifyEvidence::dispatch($item->id);

            return $item;
        }
        if (! in_array($item->state, [EvidenceState::Registered, EvidenceState::Uploading], true) || $item->upload_id === null) {
            return $item;
        }

        $staging = Keys::staging($item);
        $held = $this->heldParts($item);
        if ($held === null) {
            // A crash after the store closed the upload but before the state moved: the staged object is there.
            if ($this->store->size($staging) === null) {
                throw new ApiException(409, 'evidence.upload_closed', 'The upload no longer exists.');
            }
        } else {
            $missing = array_values(array_diff(range(1, $item->partCount()), array_keys($held)));
            if ($missing !== []) {
                throw new ApiException(422, 'evidence.upload_incomplete', 'Parts are missing or the wrong size: '.implode(', ', $missing).'.', ['parts' => array_map(strval(...), $missing)]);
            }
            $this->store->completeMultipart($staging, (string) $item->upload_id, array_values($held));
        }

        $item->advance(['state' => EvidenceState::Verifying], $by);
        VerifyEvidence::dispatch($item->id);

        return $item->refresh();
    }

    /** @return array<int, UploadedPart>|null the parts stored at the right size, by number; null when the upload is closed */
    private function heldParts(EvidenceItem $item): ?array
    {
        $parts = $this->store->listParts(Keys::staging($item), (string) $item->upload_id);
        if ($parts === null) {
            return null;
        }

        $held = [];
        foreach ($parts as $part) {
            if ($part->number >= 1 && $part->number <= $item->partCount() && $part->size === $item->expectedPartSize($part->number)) {
                $held[$part->number] = $part;
            }
        }
        ksort($held);

        return $held;
    }

    private function partSize(int $size): int
    {
        return max(config()->integer('evidence.part_size'), intdiv($size + self::MAX_PARTS - 1, self::MAX_PARTS));
    }

    /** @param array<string, mixed> $progress */
    private function create(Incident $incident, Principal $by, Provenance $provenance, ?EvidenceItem $derivedFrom, array $progress): EvidenceItem
    {
        return DB::transaction(static fn (): EvidenceItem => EvidenceItem::query()->create([
            ...$progress,
            'incident_id' => $incident->id,
            'registered_by' => $by->id,
            'source' => $provenance->source,
            'original_path' => $provenance->originalPath,
            'collector' => $provenance->collector,
            'acquired_at' => $provenance->acquiredAt,
            'claimed_sha256' => $provenance->sha256,
            'claimed_size' => $provenance->size,
            // Derived bytes may still carry what made the source Restricted; nothing declassifies them yet.
            'sensitivity' => $derivedFrom?->sensitivity === Sensitivity::Restricted ? Sensitivity::Restricted : $provenance->sensitivity,
            'derived_from_evidence_item_id' => $derivedFrom?->id,
            'default_track' => $provenance->defaultTrack,
        ]));
    }
}
