<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Entities\Entity;
use App\Incidents\Incident;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/** Fixtures for tests of State Assertions and the Estate overview. */
final class Stated
{
    public const string PATH = '/api/v1/estate';

    /**
     * A proposal of an `entity_state` Assertion.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function body(Entity $subject, string $dimension, string $value, array $overrides = []): array
    {
        return [
            'type' => 'entity_state',
            'statement' => "{$subject->reference} {$dimension} is {$value}.",
            'subject' => ['kind' => 'entity', 'id' => $subject->reference],
            'details' => ['dimension' => $dimension, 'value' => $value],
            ...$overrides,
        ];
    }

    /**
     * Proposes a State Assertion and returns its reference and Revision id.
     *
     * @param  array<string, mixed>  $overrides
     * @return array{string, string}
     */
    public static function propose(Incident $incident, Api $api, Entity $subject, string $dimension, string $value, array $overrides = []): array
    {
        $response = $api->post(Asserted::path($incident), self::body($subject, $dimension, $value, $overrides))->assertCreated();

        return [Json::string($response, 'reference'), Json::string($response, 'revision.id')];
    }

    /** Proposes a State Assertion and has a Reviewer of the Incident accept it. Returns its reference. */
    public static function accepted(Incident $incident, Api $api, Entity $subject, string $dimension, string $value): string
    {
        [$reference, $revision] = self::propose($incident, $api, $subject, $dimension, $value);
        [$reviewer] = Reviewed::reviewer($incident);
        Reviewed::review($reviewer, $incident, $reference, $revision)->assertCreated();

        return $reference;
    }

    /**
     * The overview's cell for one Entity and dimension.
     *
     * @param  TestResponse<Response>  $overview
     * @return array<string, mixed>
     */
    public static function cell(TestResponse $overview, Entity $entity, string $dimension): array
    {
        foreach (Json::rows($overview, 'data') as $row) {
            $rowEntity = $row['entity'] ?? null;
            $states = $row['states'] ?? null;
            assert(is_array($rowEntity) && is_array($states));
            if (($rowEntity['reference'] ?? null) !== $entity->reference) {
                continue;
            }
            foreach ($states as $state) {
                assert(is_array($state));
                if (($state['dimension'] ?? null) === $dimension) {
                    /** @var array<string, mixed> $state */
                    return $state;
                }
            }
        }

        throw new RuntimeException("{$entity->reference} {$dimension} is not in the overview.");
    }

    /**
     * The proposals in a cell returned by `cell()`.
     *
     * @param  array<string, mixed>  $cell
     * @return list<array<string, mixed>>
     */
    public static function pending(array $cell): array
    {
        $pending = $cell['pending'] ?? null;
        assert(is_array($pending) && array_is_list($pending));

        /** @var list<array<string, mixed>> $pending */
        return $pending;
    }
}
