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
    ) {}

    /**
     * @param  array<array-key, mixed>  $input  already passed the request rules
     *
     * @throws ValidationException
     */
    public static function parse(array $input, string $prefix = ''): self
    {
        $kind = RefKind::from(self::text($input['kind'] ?? null));
        $name = trim(self::text($input['name'] ?? null));
        $external = trim(self::text($input['external_id'] ?? null));
        $attributes = ReferenceAttributes::clean(is_array($input['attributes'] ?? null) ? $input['attributes'] : []);
        ReferenceAttributes::assertFit($kind, $attributes, "{$prefix}attributes");

        $id = match ($kind) {
            RefKind::AttackPattern => preg_match('/^T\d{4}(\.\d{3})?$/', $external) === 1
                ? $external : throw self::invalid("{$prefix}external_id", 'An Attack Pattern needs an ATT&CK id such as T1110.003'),
            RefKind::Vulnerability => preg_match('/^CVE-\d{4}-\d{4,}$/', $external = strtoupper($external)) === 1
                ? $external : throw self::invalid("{$prefix}external_id", 'A Vulnerability needs a CVE id such as CVE-2020-0796'),
            RefKind::ThreatActor, RefKind::IntrusionSet => $external === ''
                ? null : throw self::invalid("{$prefix}external_id", "A {$kind->value} has no external id"),
        };

        return new self(
            $kind,
            $kind === RefKind::Vulnerability ? $id : $name,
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
