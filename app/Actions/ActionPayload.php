<?php

declare(strict_types=1);

namespace App\Actions;

use App\Revisions\RevisionPayload;
use Carbon\CarbonImmutable;

/**
 * The full content of one Action Revision. Targets are Entity ids and `supporting` Observation ids; the time is an interval
 * with the original text, both ends optional and never filled in from elsewhere (ADR 0046).
 */
final readonly class ActionPayload implements RevisionPayload
{
    /**
     * @param  list<string>  $targets
     * @param  list<string>  $supporting
     */
    public function __construct(
        public string $summary,
        public string $actor,
        public ActionPurpose $purpose,
        public ActionStatus $status,
        public ?string $outcome,
        public ?CarbonImmutable $earliest,
        public ?CarbonImmutable $latest,
        public ?string $sourceTimestamp,
        public array $targets,
        public array $supporting,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): static
    {
        $times = static function (mixed $value): ?CarbonImmutable {
            assert($value === null || is_string($value));

            return $value === null ? null : new CarbonImmutable($value);
        };
        $ids = static function (mixed $value): array {
            assert(is_array($value));

            return array_values(array_filter($value, is_string(...)));
        };
        $summary = $data['summary'];
        $actor = $data['actor'];
        $purpose = $data['purpose'];
        $status = $data['status'];
        $outcome = $data['outcome'] ?? null;
        $source = $data['source_timestamp'] ?? null;
        assert(is_string($summary) && is_string($actor) && is_string($purpose) && is_string($status) && ($outcome === null || is_string($outcome)) && ($source === null || is_string($source)));

        return new self(
            $summary,
            $actor,
            ActionPurpose::from($purpose),
            ActionStatus::from($status),
            $outcome,
            $times($data['occurred_earliest'] ?? null),
            $times($data['occurred_latest'] ?? null),
            $source,
            $ids($data['targets']),
            $ids($data['supporting']),
        );
    }

    public function toArray(): array
    {
        return [
            'summary' => $this->summary,
            'actor' => $this->actor,
            'purpose' => $this->purpose->value,
            'status' => $this->status->value,
            'outcome' => $this->outcome,
            'occurred_earliest' => $this->earliest?->toIso8601String(),
            'occurred_latest' => $this->latest?->toIso8601String(),
            'source_timestamp' => $this->sourceTimestamp,
            'targets' => $this->targets,
            'supporting' => $this->supporting,
        ];
    }
}
