<?php

declare(strict_types=1);

namespace App\Evidence;

use App\Models\Principal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Re-hashes stored bytes against the recorded SHA-256 and writes the outcome to the Chain of Custody. */
final class VerifyContent
{
    /**
     * Settles a pending direct-to-S3 upload: registered and `collected` on a match, failed on a mismatch.
     * Safe to run twice; once settled it does nothing.
     */
    public function settle(string $evidenceId): void
    {
        $evidence = Evidence::query()->with('collector')->findOrFail($evidenceId);
        if ($evidence->status !== EvidenceStatus::Pending) {
            return;
        }
        $actual = $this->actualHash($evidence);

        DB::transaction(function () use ($evidence, $actual): void {
            $locked = Evidence::query()->whereKey($evidence->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== EvidenceStatus::Pending) {
                return;
            }
            $matches = $actual === $locked->sha256;
            $locked->forceFill(['status' => $matches ? EvidenceStatus::Registered : EvidenceStatus::Failed, 'multipart_upload_id' => null])->save();
            $uploader = Principal::query()->findOrFail($locked->author_id);
            if ($matches) {
                Custody::record($locked, $uploader, CustodyAction::Collected, app(StoreEvidence::class)->collectedDetail($locked, $uploader).' Uploaded directly to storage.', true);
            } else {
                Custody::record($locked, null, CustodyAction::Verified, 'Uploaded content DOES NOT MATCH the declared SHA-256; the item cannot be cited.');
            }
        });
    }

    /** Appends a `verified` entry for an already registered item. */
    public function recheck(Evidence $evidence, ?Principal $by): Verification
    {
        $actual = $this->actualHash($evidence);
        $matches = $actual === $evidence->sha256;
        Custody::record(
            $evidence,
            $by,
            CustodyAction::Verified,
            $matches ? 'Stored content re-hashed and matches.' : 'Stored content DOES NOT MATCH.',
            $matches,
        );

        return new Verification($actual ?? '', $matches, CarbonImmutable::instance(Date::now()));
    }

    private function actualHash(Evidence $evidence): ?string
    {
        try {
            return StoredContent::hash($evidence);
        } catch (NotFoundHttpException) {
            return null;
        }
    }
}
