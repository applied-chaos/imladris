<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Entities\Entity;
use App\Incidents\Incident;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/** Paths and bodies for tests of Investigations. */
final class Investigated
{
    public static function path(Incident $incident, string $suffix = ''): string
    {
        return "/api/v1/incidents/{$incident->reference}/investigations{$suffix}";
    }

    /**
     * The path of the Investigation a response described.
     *
     * @param  TestResponse<Response>  $investigation
     */
    public static function of(Incident $incident, TestResponse $investigation, string $suffix = ''): string
    {
        return self::path($incident, '/'.Json::string($investigation, 'reference').$suffix);
    }

    /**
     * A complete body opening an Investigation scoped to `$entity`.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function body(Entity $entity, array $overrides = []): array
    {
        return [
            'question' => 'How did the attacker reach the file server?',
            'entities' => [$entity->reference],
            'window' => ['from' => '2026-10-01T00:00:00Z', 'until' => '2026-10-15T00:00:00Z'],
            ...$overrides,
        ];
    }

    /**
     * The whole content of an Investigation as the Revision `$current` has it, with `$changes`, for a PATCH.
     *
     * @param  TestResponse<Response>  $current
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    public static function revision(TestResponse $current, array $changes = []): array
    {
        return [
            'question' => $current->json('question'),
            'status' => $current->json('status'),
            'entities' => array_column(Json::rows($current, 'entities'), 'reference'),
            'window' => ['from' => $current->json('window_from'), 'until' => $current->json('window_until')],
            'conclusion' => $current->json('conclusion'),
            'based_on' => $current->json('revision_id'),
            'reason' => 'Changing course',
            ...$changes,
        ];
    }
}
