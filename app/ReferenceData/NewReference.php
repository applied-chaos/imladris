<?php

declare(strict_types=1);

namespace App\ReferenceData;

use Illuminate\Validation\ValidationException;

/** A validated, normalised item ready to create. */
final readonly class NewReference
{
    /** @param array<string, mixed> $attributes */
    public function __construct(
        public RefKind $kind,
        public string $name,
        public ?string $externalId,
        public string $description,
        public array $attributes,
        public ?string $stixId = null,
    ) {}

    /**
     * @param  array<array-key, mixed>  $input  already passed the request rules
     *
     * @throws ValidationException
     */
    public static function parse(array $input, string $prefix = ''): self
    {
        $kind = RefKind::tryFrom(self::text($input['kind'] ?? null)) ?? throw self::invalid("{$prefix}kind", 'A kind is required');
        $name = trim(self::text($input['name'] ?? null));
        $external = trim(self::text($input['external_id'] ?? null));
        $attributes = ReferenceAttributes::clean(is_array($input['attributes'] ?? null) ? $input['attributes'] : []);
        ReferenceAttributes::assertFit($kind, $attributes, "{$prefix}attributes");

        $rule = $kind->externalIdRule();
        if ($rule === null) {
            $id = $external === '' ? null : throw self::invalid("{$prefix}external_id", "A {$kind->value} has no external id");
        } else {
            $external = $kind->profile()->namedByExternalId ? strtoupper($external) : $external;
            $id = match (true) {
                $external === '' && $kind->profile()->externalIdOptional => null,
                preg_match($rule['pattern'], $external) === 1 => $external,
                default => throw self::invalid("{$prefix}external_id", $rule['message']),
            };
        }

        return new self(
            $kind,
            $kind->profile()->namedByExternalId && $id !== null ? $id : $name,
            $id,
            self::text($input['description'] ?? null),
            $attributes,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'kind' => $this->kind->value,
            'name' => $this->name,
            'external_id' => $this->externalId,
            'description' => $this->description,
            'attributes' => $this->attributes,
        ];
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private static function invalid(string $field, string $message): ValidationException
    {
        return ValidationException::withMessages([$field => [$message]]);
    }
}
