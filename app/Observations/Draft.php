<?php

declare(strict_types=1);

namespace App\Observations;

/** A validated, canonical set of attributes for one kind, ready to be written to an Observation. */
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

    /** Keys and names longer than their 255-character columns keep a readable head and a hash of the whole, so any input length is stored and still unique per input. */
    public static function fit(string $value): string
    {
        if (mb_strlen($value) <= 255) {
            return $value;
        }

        return mb_substr($value, 0, 190).'#'.hash('sha256', $value);
    }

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
