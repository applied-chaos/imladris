<?php

declare(strict_types=1);

namespace App\Assertions;

/** The thing an Assertion is about or points at: a kind and the record's id (an Entity id is the canonical one at write time). */
final readonly class SubjectRef
{
    public function __construct(public SubjectKind $kind, public string $id) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $kind = $data['kind'];
        $id = $data['id'];
        assert(is_string($kind) && is_string($id));

        return new self(SubjectKind::from($kind), $id);
    }

    /** @return array{kind: string, id: string} */
    public function toArray(): array
    {
        return ['kind' => $this->kind->value, 'id' => $this->id];
    }
}
