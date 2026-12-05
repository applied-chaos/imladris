<?php

declare(strict_types=1);

namespace App\Observations;

/**
 * A validated, canonical set of attributes for one kind, ready to be written to an Observation. `references` holds the
 * row-backed reference fields as Observation ids (in order for a list).
 */
final readonly class Draft
{
    /**
     * @param  array<string, mixed>  $details
     * @param  array<string, string|list<string>|null>  $references
     */
    public function __construct(
        public Kind $kind,
        public array $details,
        public ?string $hostId,
        public ?string $targetId,
        public string $key,
        public string $name,
        public array $references = [],
    ) {}

    /** @return array<string, mixed> */
    public function columns(): array
    {
        $columns = [
            'details' => $this->details,
            'host_id' => $this->hostId,
            'target_id' => $this->targetId,
            'natural_key' => $this->key,
            'name' => $this->name,
        ];

        return $this->kind->definition()->rowReferences() === [] ? $columns : [...$columns, 'references' => $this->references];
    }
}
