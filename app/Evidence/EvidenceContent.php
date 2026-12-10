<?php

declare(strict_types=1);

namespace App\Evidence;

use App\Http\Api\ApiException;
use App\Models\Principal;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/** Serves a byte or line range of stored Evidence. Callers decide access first; a Restricted read is logged before any byte is returned. */
final readonly class EvidenceContent
{
    private const int CHUNK = 65_536;

    public function __construct(private ObjectStore $store) {}

    public function read(EvidenceItem $item, Reference $reference, Principal $by): ContentSlice
    {
        if ($item->state === EvidenceState::Purged) {
            throw new ApiException(410, 'evidence.purged', 'An Administrator purged this Evidence Item; its bytes are gone.');
        }
        $object = $item->object;
        if ($item->state !== EvidenceState::Stored || $object === null) {
            throw new ApiException(409, 'evidence.not_stored', 'This Evidence Item has no verified bytes to read yet.');
        }

        $slice = match ($reference->kind) {
            ReferenceKind::Bytes => $this->bytes($object, $reference),
            ReferenceKind::Lines => $this->lines($object, $reference),
            ReferenceKind::Record => throw new ApiException(422, 'evidence.range_unsupported', 'Records cannot be opened as raw content; ask for a byte or line range.'),
        };

        if ($item->sensitivity === Sensitivity::Restricted) {
            DB::transaction(static fn () => EvidenceAccessEntry::query()->create([
                'evidence_item_id' => $item->id,
                'principal_id' => $by->id,
                'requested' => (string) $reference,
                'served' => (string) $slice->served,
                'bytes_served' => strlen($slice->bytes),
                'occurred_at' => Date::now(),
            ]));
        }

        return $slice;
    }

    private function bytes(EvidenceObject $object, Reference $reference): ContentSlice
    {
        if ($reference->first >= $object->size) {
            throw $this->unsatisfiable($object);
        }
        $last = min($reference->last, $object->size - 1);
        $this->assertWithinCap($last - $reference->first + 1);

        $stream = $this->store->readRange($object->key, $reference->first, $last);
        $bytes = $stream->getContents();
        $stream->close();

        return new ContentSlice($bytes, Reference::bytes($reference->first, $last), $object->size);
    }

    private function lines(EvidenceObject $object, Reference $reference): ContentSlice
    {
        $stream = $this->store->read($object->key);
        try {
            $line = 1;
            $out = '';
            $collected = 0;
            while (! $stream->eof() && $line <= $reference->last) {
                $chunk = $stream->read(self::CHUNK);
                $offset = 0;
                $length = strlen($chunk);
                while ($offset < $length && $line <= $reference->last) {
                    $newline = strpos($chunk, "\n", $offset);
                    $end = $newline === false ? $length : $newline + 1;
                    if ($line >= $reference->first) {
                        $collected += $end - $offset;
                        $this->assertWithinCap($collected);
                        $out .= substr($chunk, $offset, $end - $offset);
                    }
                    $offset = $end;
                    $newline !== false && $line++;
                }
            }
        } finally {
            $stream->close();
        }

        if ($out === '') {
            throw $this->unsatisfiable($object);
        }
        $count = substr_count($out, "\n") + (str_ends_with($out, "\n") ? 0 : 1);

        return new ContentSlice($out, Reference::lines($reference->first, $reference->first + $count - 1), $object->size);
    }

    private function assertWithinCap(int $bytes): void
    {
        $cap = config()->integer('evidence.max_read_bytes');
        if ($bytes > $cap) {
            throw new ApiException(422, 'evidence.range_too_large', "A range may be at most {$cap} bytes; ask for a smaller one.");
        }
    }

    private function unsatisfiable(EvidenceObject $object): ApiException
    {
        return new ApiException(416, 'evidence.range_unsatisfiable', "The range starts beyond the end of the evidence ({$object->size} bytes).");
    }
}
