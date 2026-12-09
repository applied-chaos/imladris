<?php

declare(strict_types=1);

namespace App\Investigations;

use App\Revisions\RevisionPayload;
use Carbon\CarbonImmutable;

/**
 * The full content of one Investigation Revision: the question, its scope (Entity ids, stored canonical, and a time window with
 * either end optional) and where it stands. `conclusion` is the answer once concluded.
 */
final readonly class InvestigationPayload implements RevisionPayload
{
    /** @param list<string> $entities */
    public function __construct(
        public string $question,
        public InvestigationStatus $status,
        public array $entities,
        public ?CarbonImmutable $windowFrom,
        public ?CarbonImmutable $windowUntil,
        public ?string $conclusion,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): static
    {
        $time = static function (mixed $value): ?CarbonImmutable {
            assert($value === null || is_string($value));

            return $value === null ? null : new CarbonImmutable($value);
        };
        $question = $data['question'];
        $status = $data['status'];
        $entities = $data['entities'];
        $conclusion = $data['conclusion'] ?? null;
        assert(is_string($question) && is_string($status) && is_array($entities) && ($conclusion === null || is_string($conclusion)));

        return new self(
            $question,
            InvestigationStatus::from($status),
            array_values(array_filter($entities, is_string(...))),
            $time($data['window_from'] ?? null),
            $time($data['window_until'] ?? null),
            $conclusion,
        );
    }

    public function toArray(): array
    {
        return [
            'question' => $this->question,
            'status' => $this->status->value,
            'entities' => $this->entities,
            'window_from' => $this->windowFrom?->toIso8601String(),
            'window_until' => $this->windowUntil?->toIso8601String(),
            'conclusion' => $this->conclusion,
        ];
    }
}
