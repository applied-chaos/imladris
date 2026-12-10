<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Entities\Entity;
use App\Incidents\Incident;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/** Fixtures for tests of Vulnerabilities, Vulnerability Instances and their State Assertions. */
final class Vulnerable
{
    public const string PATH = '/api/v1/vulnerabilities';

    public const string VECTOR = 'CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H';

    /**
     * A complete body registering a published Vulnerability.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function body(string $identifier = 'CVE-2024-3094', array $overrides = []): array
    {
        return [
            'kind' => 'cve',
            'identifier' => $identifier,
            'title' => 'Backdoor in the xz compression library',
            'cwes' => ['CWE-506'],
            'cvss' => self::VECTOR,
            ...$overrides,
        ];
    }

    /** Registers a Vulnerability and returns its reference. */
    public static function register(Api $api, string $identifier = 'CVE-2024-3094'): string
    {
        return Json::string($api->post(self::PATH, self::body($identifier))->assertCreated(), 'reference');
    }

    public static function instances(Incident $incident, string $suffix = ''): string
    {
        return "/api/v1/incidents/{$incident->reference}/vulnerability-instances{$suffix}";
    }

    /** Records a Vulnerability on an Entity in the Incident and returns the Instance reference. */
    public static function instance(Incident $incident, Api $api, string $vulnerability, Entity $entity): string
    {
        return Json::string($api->post(self::instances($incident), ['vulnerability' => $vulnerability, 'entity' => $entity->reference]), 'reference');
    }

    /**
     * A proposal of a `vulnerability_state` Assertion about an Instance.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function stateBody(string $instance, string $dimension, string $value, array $overrides = []): array
    {
        return [
            'type' => 'vulnerability_state',
            'statement' => "{$instance} {$dimension} is {$value}.",
            'subject' => ['kind' => 'vulnerability_instance', 'id' => $instance],
            'details' => ['dimension' => $dimension, 'value' => $value],
            ...$overrides,
        ];
    }

    /**
     * Proposes a state and returns its Assertion reference and Revision id.
     *
     * @return array{string, string}
     */
    public static function propose(Incident $incident, Api $api, string $instance, string $dimension, string $value): array
    {
        $response = $api->post(Asserted::path($incident), self::stateBody($instance, $dimension, $value))->assertCreated();

        return [Json::string($response, 'reference'), Json::string($response, 'revision.id')];
    }

    /** Proposes a state and has a Reviewer of the Incident accept it. */
    public static function accepted(Incident $incident, Api $api, string $instance, string $dimension, string $value): string
    {
        [$reference, $revision] = self::propose($incident, $api, $instance, $dimension, $value);
        [$reviewer] = Reviewed::reviewer($incident);
        Reviewed::review($reviewer, $incident, $reference, $revision)->assertCreated();

        return $reference;
    }

    /**
     * One dimension of an Instance in a response that carries `states`.
     *
     * @param  array<string, mixed>  $instance
     * @return array<string, mixed>
     */
    public static function cell(array $instance, string $dimension): array
    {
        $states = $instance['states'] ?? null;
        assert(is_array($states));
        foreach ($states as $state) {
            assert(is_array($state));
            if (($state['dimension'] ?? null) === $dimension) {
                /** @var array<string, mixed> $state */
                return $state;
            }
        }

        throw new RuntimeException("No {$dimension} cell.");
    }

    /**
     * The one Instance row of a list response.
     *
     * @param  TestResponse<Response>  $response
     * @return array<string, mixed>
     */
    public static function only(TestResponse $response): array
    {
        $rows = Json::rows($response, 'data');
        if (count($rows) !== 1) {
            throw new RuntimeException('Expected exactly one Instance, got '.count($rows).'.');
        }

        return $rows[0];
    }
}
