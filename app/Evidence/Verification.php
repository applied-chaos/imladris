<?php

declare(strict_types=1);

namespace App\Evidence;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use Psr\Http\Message\StreamInterface;

/** The work of `VerifyEvidence`, written so every step converges when repeated: the end state is the same whatever ran before. */
final readonly class Verification
{
    private const int CHUNK = 8_388_608;

    public function __construct(private ObjectStore $store) {}

    public function run(string $itemId): void
    {
        $item = EvidenceItem::query()->find($itemId);
        if ($item === null) {
            return;
        }
        if ($item->state === EvidenceState::Stored) {
            $this->store->delete(Keys::staging($item));

            return;
        }
        if ($item->state !== EvidenceState::Verifying) {
            return;
        }

        $staging = Keys::staging($item);
        if ($item->source_uri !== null && $this->store->size($staging) === null) {
            $source = ImportSource::parse($item->source_uri);
            if ($source === null || $this->store->size($source->key, $source->bucket) === null) {
                $this->fail($item, 'The source object no longer exists.');

                return;
            }
            $this->store->copyFrom($source->bucket, $source->key, $staging);
        }
        if ($this->store->size($staging) === null) {
            $this->fail($item, 'The staged object is missing.');

            return;
        }

        [$digest, $size] = $this->measure($this->store->read($staging));
        if ($digest !== $item->claimed_sha256 || $size !== $item->claimed_size) {
            $this->fail($item, "The bytes do not match the claim: claimed {$item->claimed_sha256} ({$item->claimed_size} bytes), found {$digest} ({$size} bytes).", $digest, $size);

            return;
        }

        $this->store($item, $digest, $size);
        $this->store->delete($staging);
    }

    /** The job's last retry failed: record it so the Item is not left verifying forever. Staging is kept. */
    public function giveUp(string $itemId, string $reason): void
    {
        $item = EvidenceItem::query()->find($itemId);
        if ($item !== null && $item->state === EvidenceState::Verifying) {
            $this->fail($item, "Verification stopped: {$reason}");
        }
    }

    private function store(EvidenceItem $item, string $digest, int $size): void
    {
        $key = Keys::original($digest);
        // One writer per digest at a time, so two Items with the same bytes never both copy into originals.
        $lock = crc32($digest);
        DB::select('select pg_advisory_lock(?::bigint)', [$lock]);
        try {
            $held = $this->store->size($key);
            if ($held === null) {
                $this->store->copyFrom($this->store->bucket(), Keys::staging($item), $key);
            } elseif ($held !== $size) {
                throw new LogicException("{$key} holds {$held} bytes but the verified bytes are {$size}; refusing to overwrite it.");
            }

            DB::transaction(function () use ($item, $digest, $size, $key): void {
                EvidenceObject::query()->insertOrIgnore([
                    'id' => (string) Str::uuid7(),
                    'sha256' => $digest,
                    'size' => $size,
                    'key' => $key,
                    'created_at' => Date::now(),
                ]);
                $object = EvidenceObject::query()->where('sha256', $digest)->firstOrFail();
                $item->update([
                    'state' => EvidenceState::Stored,
                    'evidence_object_id' => $object->id,
                    'actual_sha256' => $digest,
                    'actual_size' => $size,
                    'failure' => null,
                    'verified_at' => Date::now(),
                ]);
            });
        } finally {
            DB::select('select pg_advisory_unlock(?::bigint)', [$lock]);
        }
    }

    private function fail(EvidenceItem $item, string $reason, ?string $digest = null, ?int $size = null): void
    {
        $item->update(['state' => EvidenceState::Failed, 'failure' => $reason, 'actual_sha256' => $digest, 'actual_size' => $size]);
    }

    /** @return array{string, int} */
    private function measure(StreamInterface $stream): array
    {
        $hash = hash_init('sha256');
        $size = 0;
        while (! $stream->eof()) {
            $chunk = $stream->read(self::CHUNK);
            hash_update($hash, $chunk);
            $size += strlen($chunk);
        }
        $stream->close();

        return [hash_final($hash), $size];
    }
}
