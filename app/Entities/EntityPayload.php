<?php

declare(strict_types=1);

namespace App\Entities;

use App\Revisions\RevisionPayload;

/** The full content of one Entity Revision: what it is, its name, and every Entity Identifier it has had or has. */
final readonly class EntityPayload implements RevisionPayload
{
    /** @param list<EntityIdentifier> $identifiers */
    public function __construct(
        public EntityKind $kind,
        public string $name,
        public ?string $description,
        public array $identifiers,
        public ?string $mergedInto = null,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): static
    {
        $kind = $data['kind'];
        $name = $data['name'];
        $description = $data['description'] ?? null;
        $identifiers = $data['identifiers'];
        $mergedInto = $data['merged_into'] ?? null;
        assert(is_string($kind) && is_string($name) && ($description === null || is_string($description)) && is_array($identifiers) && ($mergedInto === null || is_string($mergedInto)));

        return new self(
            EntityKind::from($kind),
            $name,
            $description,
            array_values(array_map(static function (mixed $row): EntityIdentifier {
                assert(is_array($row));

                /** @var array<string, mixed> $row */
                return EntityIdentifier::fromArray($row);
            }, $identifiers)),
            $mergedInto,
        );
    }

    /** The same content redirected to the Entity with id `$id` (a merge, ADR 0047), or `null` for none. */
    public function withMergedInto(?string $id): self
    {
        return new self($this->kind, $this->name, $this->description, $this->identifiers, $id);
    }

    /** @param list<EntityIdentifier> $identifiers */
    public function withIdentifiers(array $identifiers): self
    {
        return new self($this->kind, $this->name, $this->description, $identifiers, $this->mergedInto);
    }

    public function toArray(): array
    {
        return [
            'kind' => $this->kind->value,
            'name' => $this->name,
            'description' => $this->description,
            'identifiers' => array_map(static fn (EntityIdentifier $identifier): array => $identifier->toArray(), $this->identifiers),
            'merged_into' => $this->mergedInto,
        ];
    }
}
