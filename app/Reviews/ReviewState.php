<?php

declare(strict_types=1);

namespace App\Reviews;

/**
 * Where one Assertion Revision stands in review. `latest` is the Review that set `disposition`; `changes` is everything found
 * behind the Revision (all of it, so the page can show what a Reviewer should know), and `status` is stale when any happened after `latest`.
 */
final readonly class ReviewState
{
    /** @param list<SupportChange> $changes oldest first */
    public function __construct(
        public Disposition $disposition,
        public ReviewStatus $status,
        public ?Review $latest,
        public array $changes,
        public IndependentSupport $support,
    ) {}

    /** Whether a Reviewer should look at it again: never reviewed or stale, and not withdrawn. */
    public function needsReview(): bool
    {
        return $this->disposition !== Disposition::Withdrawn && $this->status !== ReviewStatus::Reviewed;
    }

    public function changedSinceReview(SupportChange $change): bool
    {
        return $this->latest !== null && $change->at > $this->latest->recorded_at;
    }
}
