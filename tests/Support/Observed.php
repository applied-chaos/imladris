<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Evidence\EvidenceItem;
use App\Incidents\Incident;
use App\Incidents\Role;
use App\Models\Principal;
use Illuminate\Support\Facades\Queue;

/** Bodies and fixtures for tests that submit Observations. */
final class Observed
{
    private static ?FakeObjectStore $store = null;

    private static ?int $app = null;

    /** A stored Evidence Item on the Incident (uploaded to the fake store and verified). */
    /** @param array<string, mixed> $overrides registration fields, such as `sensitivity` or `derived_from` */
    public static function evidence(Incident $incident, string $bytes = "line one\nline two\nline three\n", ?Principal $by = null, array $overrides = []): EvidenceItem
    {
        config(['evidence.part_size' => 64]);
        Queue::fake();

        // One fake per application (that is, per test): installing another would orphan the first Item's parts.
        if (self::$app !== spl_object_id(app())) {
            self::$store = FakeObjectStore::install();
            self::$app = spl_object_id(app());
        }
        assert(self::$store instanceof FakeObjectStore);

        return Evidence::verify(Evidence::upload(Api::as($by ?? Incidents::holding(Role::Investigator, $incident)), self::$store, $incident, $bytes, $overrides));
    }

    /**
     * An OCSF 1.10.0 Authentication event as OpenSSH would produce it, with no `time` (the log line has no year).
     *
     * @return array<string, mixed>
     */
    public static function authentication(string $user = 'deploy', string $ip = '203.0.113.7'): array
    {
        return [
            'class_uid' => 3002,
            'category_uid' => 3,
            'activity_id' => 1,
            'type_uid' => 300201,
            'severity_id' => 1,
            'status_id' => 1,
            'metadata' => ['version' => '1.10.0', 'product' => ['name' => 'OpenSSH']],
            'user' => ['name' => $user],
            'src_endpoint' => ['ip' => $ip],
            'dst_endpoint' => ['hostname' => 'web-03'],
        ];
    }

    /**
     * A complete submission body citing `$item`.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function body(EvidenceItem $item, array $overrides = []): array
    {
        return [
            'kind' => 'ocsf',
            'event' => self::authentication(),
            'source_fields' => ['raw' => 'Oct 14 03:14:07 web-03 sshd[991]: Accepted publickey for deploy from 203.0.113.7'],
            'occurred' => [
                'earliest' => '2026-10-14T02:14:07Z',
                'latest' => '2026-10-14T02:14:07Z',
                'source_timestamp' => 'Oct 14 03:14:07',
                'source_timezone' => 'Europe/London',
                'timezone_assumed' => true,
            ],
            'evidence' => [['item' => $item->reference, 'reference' => 'lines:1-1']],
            'provenance' => ['method' => 'parser', 'tool' => 'sshd-parser', 'tool_version' => '1.0'],
            ...$overrides,
        ];
    }

    public static function path(Incident $incident, string $suffix = ''): string
    {
        return "/api/v1/incidents/{$incident->reference}/observations{$suffix}";
    }
}
