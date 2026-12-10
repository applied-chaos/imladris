<?php

declare(strict_types=1);

namespace App\Assertions;

/**
 * One support or contradiction link of an Assertion Revision. It names an Observation (immutable, so its id is enough) or one exact
 * Revision of another Assertion, so it keeps meaning what it meant when it was made (ADR 0041).
 */
final readonly class AssertionLink
{
    private function __construct(
        public LinkRelation $relation,
        public ?string $observationId,
        public ?string $assertionId,
        public ?string $revisionId,
    ) {}

    public static function toObservation(LinkRelation $relation, string $observationId): self
    {
        return new self($relation, $observationId, null, null);
    }

    public static function toRevision(LinkRelation $relation, string $assertionId, string $revisionId): self
    {
        return new self($relation, null, $assertionId, $revisionId);
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $relation = $data['relation'];
        $observation = $data['observation_id'] ?? null;
        $assertion = $data['assertion_id'] ?? null;
        $revision = $data['revision_id'] ?? null;
        assert(is_string($relation) && ($observation === null || is_string($observation)) && ($assertion === null || is_string($assertion)) && ($revision === null || is_string($revision)));

        return new self(LinkRelation::from($relation), $observation, $assertion, $revision);
    }

    /** @return array<string, string> */
    public function toArray(): array
    {
        return $this->observationId !== null
            ? ['relation' => $this->relation->value, 'observation_id' => $this->observationId]
            : ['relation' => $this->relation->value, 'assertion_id' => (string) $this->assertionId, 'revision_id' => (string) $this->revisionId];
    }
}
