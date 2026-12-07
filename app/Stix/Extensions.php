<?php

declare(strict_types=1);

namespace App\Stix;

/** The STIX extension definitions imladris uses (ADR 0021), each included in a bundle only when an object carries it. */
final class Extensions
{
    public const string CLAIM = 'x-imladris-claim';

    public const string VERDICT = 'x-imladris-verdict';

    public const string EXPOSURE = 'x-imladris-exposure';

    public const string EXPORT = 'x-imladris-export';

    public const string HOST = 'x-imladris-host';

    public const string PROCESS = 'x-imladris-process';

    public const string EVIDENCE = 'x-imladris-evidence';

    public const string EVENT = 'x-imladris-event';

    public const string COURSE_OF_ACTION = 'x-imladris-course-of-action';

    /** Fixed so a definition never looks newer to a consumer than the last time its meaning changed. */
    public const string CREATED = '2026-12-04T00:00:00.000Z';

    public const string VERSION = '1.0.0';

    /** Definitions whose meaning changed after the first release: version and `modified`. */
    private const array REVISIONS = [
        self::EVENT => ['1.3.0', '2026-12-15T00:00:00.000Z'],
    ];

    public const string TLP_2_0 = 'extension-definition--60a3c5c5-0d10-413e-aab3-9e08dde9e88d';

    private const array DEFINITIONS = [
        self::CLAIM => ['property-extension', 'Review and sharing state of a claim: its code, PAP, Support (Findings) and the Citations behind it. Citations to Restricted Evidence or Evidence above the Export Ceiling are withheld and counted in citations_withheld.'],
        self::VERDICT => ['property-extension', 'The Verdicts recorded on an observable: code, verdict (malware-result-ov), confidence and Citations.'],
        self::EXPOSURE => ['property-extension', 'An exposed-to relationship from a Host: its status (suspected, confirmed, exploited, remediated) and the Service it concerns.'],
        self::EXPORT => ['property-extension', 'Where an Incident export came from and what the Export Ceiling held back.'],
        self::COURSE_OF_ACTION => ['property-extension', 'Progress of a course-of-action: status (planned, in_progress, done), due date, when it was done and, only when individuals are named, its owner.'],
        self::PROCESS => ['property-extension', 'What STIX has no field for on a process: the process_guid the sensor gave it and its integrity_level.'],
        self::HOST => ['new-sco', 'A Host: a machine seen in an Incident, with the Services found on it.'],
        self::EVIDENCE => ['new-sdo', 'Evidence: a preserved item described by hash, name, media type, size, collection time and a custody summary. Never its content.'],
        self::EVENT => ['new-sdo', 'An Event on an Incident Timeline: something that happened (name is its title, description the detail), when, and what it concerns. observed_data_ref names the observed-data object that carries the same times for standard consumers. actor_side (attacker, responder, other, unknown), basis (measured, inferred, assumed, owner-stated, unresolved) and confidence when known; x_imladris_source_refs and x_imladris_target_refs name the exported observables it links as source and target (also in observable_refs).'],
    ];

    public static function id(string $name): string
    {
        return Ids::own('extension-definition', $name);
    }

    /** @return array<string, mixed> */
    public static function definition(string $name, string $createdByRef): array
    {
        [$type, $description] = self::DEFINITIONS[$name];

        return [
            'type' => 'extension-definition',
            'spec_version' => '2.1',
            'id' => self::id($name),
            'created_by_ref' => $createdByRef,
            'created' => self::CREATED,
            'modified' => self::REVISIONS[$name][1] ?? self::CREATED,
            'name' => $name,
            'description' => $description,
            'schema' => "Imladris {$name} {$type}: properties are described in the description and in the Imladris documentation.",
            'version' => self::REVISIONS[$name][0] ?? self::VERSION,
            'extension_types' => [$type],
        ];
    }

    /** @return array<string, mixed> */
    public static function tlpDefinition(): array
    {
        return [
            'type' => 'extension-definition',
            'spec_version' => '2.1',
            'id' => self::TLP_2_0,
            'created' => '2022-10-01T00:00:00.000Z',
            'modified' => '2022-10-01T00:00:00.000Z',
            'name' => 'TLP 2.0',
            'description' => 'This defines TLP 2.0 as a STIX extension',
            'schema' => 'https://github.com/oasis-open/cti-stix-common-objects/tree/master/extension-definition-specifications/tlp-2.0',
            'version' => '1.0.0',
            'extension_types' => ['property-extension'],
        ];
    }
}
