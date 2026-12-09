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
        public bool $judgedRevision,
        public array $changes,
        public IndependentSupport $support,
    ) {}

    /**
     * Whether the Assertion stands at `$disposition` for filters and reports. A Reviewer's decision holds only for the Revision they
     * judged: a revised Assertion keeps its Disposition for display, but is not accepted (or disputed...) until its Revision is reviewed.
     */
    public function holds(Disposition $disposition): bool
    {
        return $this->disposition === $disposition && ($this->judgedRevision || $disposition === Disposition::Proposed || $disposition === Disposition::Withdrawn);
    }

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
