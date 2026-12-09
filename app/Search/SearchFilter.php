<?php

declare(strict_types=1);

namespace App\Search;

use App\Assertions\Confidence;
use App\Entities\Entity;
use App\Entities\IdentifierNamespace;
use App\Incidents\Incident;
use App\Reviews\Disposition;
use App\Reviews\ReviewStatus;
use Carbon\CarbonImmutable;

/**
 * What narrows a search. `text` is what a person typed unless it is a reference or UUID, which is `lookup` instead (a lookup
 * reaches every kind and ignores every filter but `incident` and `kind`). `identifier` is an Entity Identifier looked up at `at`
 * (now when null); its Entity then acts as `entity`. `type` is an OCSF class name, an Assertion type or an Action purpose;
 * `confidence`, `disposition` and `review_status` exist on Assertions only; `from` and `to` keep records whose interval overlaps.
 * `matchesNothing` is set when a named Incident or Entity does not exist, so the answer is empty and never says which.
 */
final readonly class SearchFilter
{
    public function __construct(
        public ?string $text = null,
        public ?Lookup $lookup = null,
        public ?SearchKind $kind = null,
        public ?Incident $incident = null,
        public ?Entity $entity = null,
        public ?IdentifierNamespace $namespace = null,
        public ?string $identifier = null,
        public ?CarbonImmutable $at = null,
        public ?string $type = null,
        public ?CarbonImmutable $from = null,
        public ?CarbonImmutable $to = null,
        public ?Confidence $confidence = null,
        public ?Disposition $disposition = null,
        public ?ReviewStatus $reviewStatus = null,
        public bool $matchesNothing = false,
    ) {}

    /** Whether anything was asked: a search with only `kind` would list everything of that kind. */
    public function hasCriteria(): bool
    {
        return $this->matchesNothing || $this->text !== null || $this->lookup !== null || $this->identifier !== null || $this->incident !== null || $this->entity !== null
            || $this->type !== null || $this->from !== null || $this->to !== null || $this->assertionOnly();
    }

    public function assertionOnly(): bool
    {
        return $this->confidence !== null || $this->disposition !== null || $this->reviewStatus !== null;
    }

    /** Whether a filter only some records can honour is set (an Entity link, a type, a time, or an Assertion-only field). */
    public function narrowsRecords(): bool
    {
        return $this->entity !== null || $this->type !== null || $this->from !== null || $this->to !== null || $this->assertionOnly();
    }
}
