<?php

declare(strict_types=1);

namespace App\ReferenceData;

/** The fields of a change that were actually given. */
final readonly class ReferencePatch
{
    /**
     * @param  array<string, mixed>  $attributes  replace the stored values key by key
     * @param  list<string>  $removeAttributes  keys to delete from the stored values
     */
    public function __construct(
        public ?string $name = null,
        public ?string $description = null,
        public array $attributes = [],
        public array $removeAttributes = [],
    ) {}

    /** @param array<array-key, mixed> $input */
    public static function parse(array $input): self
    {
        $name = $input['name'] ?? null;
        $description = $input['description'] ?? null;

        return new self(
            is_string($name) ? trim($name) : null,
            is_string($description) ? $description : null,
            ReferenceAttributes::clean(is_array($input['attributes'] ?? null) ? $input['attributes'] : []),
        );
    }

    public function isEmpty(): bool
    {
        return $this->name === null && $this->description === null && $this->attributes === [] && $this->removeAttributes === [];
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter([
            'name' => $this->name,
            'description' => $this->description,
            'attributes' => $this->attributes === [] ? null : $this->attributes,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
