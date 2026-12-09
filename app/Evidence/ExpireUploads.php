<?php

declare(strict_types=1);

namespace App\Evidence;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/** Fails uploads nobody finished and aborts multipart uploads no Item names, freeing their parts. Safe to run again at any point. */
final readonly class ExpireUploads
{
    public function __construct(private ObjectStore $store) {}

    /** @return array{expired: int, aborted: int} */
    public function run(): array
    {
        return ['expired' => $this->expireItems(), 'aborted' => $this->abortOrphans()];
    }

    private function expireItems(): int
    {
        $expired = 0;
        EvidenceItem::query()
            ->whereIn('state', [EvidenceState::Registered, EvidenceState::Uploading])
            ->where('updated_at', '<', Date::now()->subHours(config()->integer('evidence.upload_expiry_hours')))
            ->each(function (EvidenceItem $item) use (&$expired): void {
                // Aborted first: a crash after it leaves the Item waiting, and the next run fails it.
                if ($item->upload_id !== null) {
                    $this->store->abortMultipart(Keys::staging($item), $item->upload_id);
                }
                $failed = DB::transaction(static function () use ($item): bool {
                    $current = EvidenceItem::query()->lockForUpdate()->find($item->id);
                    if ($current === null || ! in_array($current->state, [EvidenceState::Registered, EvidenceState::Uploading], true)) {
                        return false;
                    }
                    $current->advance(['state' => EvidenceState::Failed, 'failure' => 'The upload was abandoned and expired before it was completed.']);

                    return true;
                });
                $failed && $expired++;
            });

        return $expired;
    }

    private function abortOrphans(): int
    {
        $cutoff = Date::now()->subMinutes(config()->integer('evidence.orphan_upload_minutes'));
        $aborted = 0;
        foreach ($this->store->listOpenUploads('staging/') as $upload) {
            if ($upload->initiatedAt->greaterThan($cutoff)) {
                continue;
            }
            $named = EvidenceItem::query()
                ->where('upload_id', $upload->uploadId)
                ->whereIn('state', [EvidenceState::Registered, EvidenceState::Uploading])
                ->exists();
            if (! $named) {
                $this->store->abortMultipart($upload->key, $upload->uploadId);
                $aborted++;
            }
        }

        return $aborted;
    }
}
