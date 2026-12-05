<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Observations\Kind;
use App\Observations\KindDefinitions;
use App\Observations\Kinds\KindDefinition;
use App\Observations\Kinds\ReferenceField;

/** A test-only definition with one single and one list typed reference; no shipped kind has either yet. Replaces Kind::Identity. */
final class ReferencingKind extends KindDefinition
{
    public static function install(): void
    {
        app(KindDefinitions::class)->replace(Kind::Identity, new self);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'owner' => ['nullable', 'string', 'regex:/^[A-Z]{2}-\d+$/'],
            'members' => ['nullable', 'array'],
            'members.*' => ['string', 'regex:/^[A-Z]{2}-\d+$/'],
        ];
    }

    public function references(): array
    {
        return ['owner' => ReferenceField::to(Kind::Host), 'members' => ReferenceField::listOf(Kind::Host, Kind::IpAddress)];
    }

    public function normalise(array $valid): array
    {
        return ['name' => self::text($valid['name'] ?? null)];
    }

    public function key(array $details, ?string $hostId, ?string $targetId): string
    {
        return $this->keyWith($details, $hostId, $targetId, []);
    }

    public function keyWith(array $details, ?string $hostId, ?string $targetId, array $references): string
    {
        $owner = $references['owner'] ?? null;

        return self::text($details['name'] ?? null).'|'.(is_string($owner) ? $owner : '-');
    }

    public function display(array $details, ?string $hostCode, ?string $targetCode): string
    {
        return self::text($details['name'] ?? null);
    }
}
