<?php

declare(strict_types=1);

namespace App\Data;

use App\Redactions\RedactionReview;
use App\Redactions\RedactionSubject;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * An Assertion or Published Report that may quote content a Purge removed: `subject_reference` is what to look at again, `purged_reference`
 * the Evidence Item or Observation that was purged. Open until a Reviewer clears it (`cleared_at` null), with a note saying what was decided.
 */
#[TypeScript]
final class RedactionReviewData extends Data
{
    public function __construct(
        public string $id,
        public int $version,
        public string $incident_reference,
        public RedactionSubject $subject_type,
        public string $subject_id,
        public string $subject_reference,
        public string $purged_reference,
        public string $opened_at,
        public ?string $cleared_at,
        public ?string $cleared_by,
        public ?string $note,
    ) {}

    /** Load `RedactionReview::RELATIONS` first. */
    public static function fromReview(RedactionReview $review): self
    {
        return new self(
            $review->id,
            $review->version,
            $review->incident->reference,
            $review->subject_type,
            $review->subject_id,
            $review->subject_reference,
            $review->purged_reference,
            $review->created_at->toIso8601String(),
            $review->cleared_at?->toIso8601String(),
            $review->clearer?->username,
            $review->note,
        );
    }
}
