<?php

declare(strict_types=1);

namespace App\Assertions;

use App\Revisions\RevisionPayload;

/**
 * The full content of one Assertion Revision. `details` is validated against the JSON Schema of `type` at `typeSchemaVersion`
 * (null means none given), so an old Revision keeps the schema it was written under. `withdrawn` is the author's withdrawal; a
 * Review's Disposition (#137) lives outside the payload.
 */
final readonly class AssertionPayload implements RevisionPayload
{
    /**
     * @param  array<string, mixed>|null  $details
     * @param  list<string>  $mitreTechniques
     * @param  list<AssertionLink>  $links
     */
    public function __construct(
        public AssertionType $type,
        public int $typeSchemaVersion,
        public string $statement,
        public ?array $details,
        public ?SubjectRef $subject,
        public ?SubjectRef $object,
        public OccurredInterval $occurred,
        public array $mitreTechniques,
        public array $links,
        public bool $withdrawn = false,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): static
    {
        $type = $data['type'];
        $version = $data['type_schema_version'];
        $statement = $data['statement'];
        $details = $data['details'] ?? null;
        $subject = $data['subject'] ?? null;
        $object = $data['object'] ?? null;
        $occurred = $data['occurred'];
        $mitre = $data['mitre_techniques'];
        $links = $data['links'];
        assert(is_string($type) && is_int($version) && is_string($statement) && ($details === null || is_array($details)) && ($subject === null || is_array($subject)) && ($object === null || is_array($object)) && is_array($occurred) && is_array($mitre) && is_array($links));

        /** @var array<string, mixed>|null $details */
        /** @var array<string, mixed>|null $subject */
        /** @var array<string, mixed>|null $object */
        /** @var array<string, mixed> $occurred */

        return new self(
            AssertionType::from($type),
            $version,
            $statement,
            $details,
            $subject === null ? null : SubjectRef::fromArray($subject),
            $object === null ? null : SubjectRef::fromArray($object),
            OccurredInterval::fromArray($occurred),
            array_values(array_filter($mitre, is_string(...))),
            array_values(array_map(static function (mixed $link): AssertionLink {
                assert(is_array($link));

                /** @var array<string, mixed> $link */
                return AssertionLink::fromArray($link);
            }, $links)),
            ($data['withdrawn'] ?? false) === true,
        );
    }

    public function toArray(): array
    {
        return [
            'type' => $this->type->value,
            'type_schema_version' => $this->typeSchemaVersion,
            'statement' => $this->statement,
            'details' => $this->details,
            'subject' => $this->subject?->toArray(),
            'object' => $this->object?->toArray(),
            'occurred' => $this->occurred->toArray(),
            'mitre_techniques' => $this->mitreTechniques,
            'links' => array_map(static fn (AssertionLink $link): array => $link->toArray(), $this->links),
            'withdrawn' => $this->withdrawn,
        ];
    }

    public function withdrawn(): self
    {
        return new self($this->type, $this->typeSchemaVersion, $this->statement, $this->details, $this->subject, $this->object, $this->occurred, $this->mitreTechniques, $this->links, true);
    }

    /** Whether any link supports the claim: an Assertion with none is a Hypothesis (Glossary), shown as such. */
    public function isSupported(): bool
    {
        foreach ($this->links as $link) {
            if ($link->relation === LinkRelation::Supports) {
                return true;
            }
        }

        return false;
    }
}
