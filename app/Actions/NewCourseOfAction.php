<?php

declare(strict_types=1);

namespace App\Actions;

use App\Citations\NewCitation;
use App\Timeline\Rules\AwareTimestamp;
use Carbon\CarbonImmutable;

final readonly class NewCourseOfAction
{
    /**
     * @param  string|null  $owner  username of a person who is a member of the Incident
     * @param  list<NewActionTarget>  $targets
     * @param  list<NewCitation>  $citations
     */
    public function __construct(
        public string $name,
        public string $description = '',
        public ActionStatus $status = ActionStatus::Planned,
        public ?string $owner = null,
        public ?CarbonImmutable $due = null,
        public ?CarbonImmutable $doneAt = null,
        public ?int $confidence = null,
        public array $targets = [],
        public array $citations = [],
    ) {}

    /** @param array<mixed> $input validated */
    public static function fromInput(array $input): self
    {
        $string = static fn (string $key): string => is_string($input[$key] ?? null) ? $input[$key] : '';
        $due = $input['due'] ?? null;
        $doneAt = $input['done_at'] ?? null;
        $owner = $input['owner'] ?? null;
        $targets = is_array($input['targets'] ?? null) ? $input['targets'] : [];
        $citations = is_array($input['citations'] ?? null) ? $input['citations'] : [];

        return new self(
            $string('name'),
            $string('description'),
            ActionStatus::tryFrom($string('status')) ?? ActionStatus::Planned,
            is_string($owner) && $owner !== '' ? $owner : null,
            is_string($due) && $due !== '' ? CarbonImmutable::parse($due)->startOfDay() : null,
            is_string($doneAt) && $doneAt !== '' ? AwareTimestamp::read($doneAt) : null,
            isset($input['confidence']) && is_int($input['confidence']) ? $input['confidence'] : null,
            self::targetsOf($targets),
            array_values(array_map(static fn (mixed $c): NewCitation => NewCitation::fromInput(is_array($c) ? $c : []), $citations)),
        );
    }

    /**
     * @param  array<mixed>  $targets
     * @return list<NewActionTarget>
     */
    public static function targetsOf(array $targets): array
    {
        return array_values(array_map(static fn (mixed $t): NewActionTarget => NewActionTarget::fromInput(is_array($t) ? $t : []), $targets));
    }
}
