<?php

declare(strict_types=1);

namespace App\Stix;

use App\Exports\ExportCeiling;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Models\PrincipalKind;
use App\Records\Markings;
use App\Records\Record;
use App\Records\Tlp;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** One export in progress: the objects collected so far and the helpers every mapping step shares. */
final class Run
{
    private const array MARKINGS = [
        'CLEAR' => ['marking-definition--94868c89-83c2-464b-929b-a1a8aa3c8487', 'TLP:CLEAR', 'clear'],
        'GREEN' => ['marking-definition--bab4a63c-aed9-4cf5-a766-dfca5abac2bb', 'TLP:GREEN', 'green'],
        'AMBER' => ['marking-definition--55d920b0-5e8b-4f79-9ee9-91f868d9b421', 'TLP:AMBER', 'amber'],
        'AMBER+STRICT' => ['marking-definition--939a9414-2ddd-4d32-a0cd-375ea402b003', 'TLP:AMBER+STRICT', 'amber+strict'],
        'RED' => ['marking-definition--e828b379-4e03-4974-9ac4-e53a884c97c1', 'TLP:RED', 'red'],
    ];

    /** @var array<string, array<string, mixed>> */
    public array $objects = [];

    public int $omittedAboveCeiling = 0;

    public int $citationsWithheld = 0;

    public readonly ExportCeiling $ceiling;

    public readonly string $organisation;

    /** @var array<string, CarbonImmutable> */
    private array $modified = [];

    /** @var array<string, string> principal id to identity ref */
    private array $authors = [];

    private readonly Labels $labels;

    public function __construct(public readonly Incident $incident, public readonly StixSettings $settings)
    {
        $this->labels = new Labels($incident);
        $this->ceiling = new ExportCeiling($incident, $settings->ceiling ?? $incident->default_tlp);
        $since = Incident::query()->min('created_at');
        $at = CarbonImmutable::parse(is_string($since) ? $since : 'now');
        $this->organisation = $this->add(self::identity(self::organisationName(), 'organization', $at));
    }

    private static function organisationName(): string
    {
        $name = config('stix.organisation');

        return is_string($name) && $name !== '' ? $name : 'Imladris';
    }

    /** @param array<string, mixed> $object */
    public function add(array $object): string
    {
        $id = $object['id'];
        assert(is_string($id));
        $this->objects[$id] ??= $object;

        return $id;
    }

    /** Raises `modified` of an object whose extension content a later record changed. */
    public function touch(string $id, CarbonInterface $at): void
    {
        $at = CarbonImmutable::instance($at);
        $object = $this->objects[$id] ?? [];
        if (isset($object['modified']) && (! isset($this->modified[$id]) || $at > $this->modified[$id])) {
            $this->modified[$id] = $at;
        }
    }

    /** @param array<string, mixed> $body */
    public function extend(string $id, string $name, array $body, string $type = 'property-extension'): void
    {
        $this->add(Extensions::definition($name, $this->organisation));
        $object = $this->objects[$id];
        $extensions = is_array($object['extensions'] ?? null) ? $object['extensions'] : [];
        $extensions[Extensions::id($name)] = ['extension_type' => $type, ...$body];
        $this->objects[$id]['extensions'] = $extensions;
    }

    /**
     * Adds an entry to a list property of an object already collected.
     *
     * @param  array<string, mixed>  $entry
     */
    public function push(string $id, string $property, array $entry): void
    {
        $list = is_array($this->objects[$id][$property] ?? null) ? $this->objects[$id][$property] : [];
        $list[] = $entry;
        $this->objects[$id][$property] = $list;
    }

    /**
     * Adds an entry to a list inside an extension, creating the extension when the object has none yet.
     *
     * @param  array<string, mixed>  $entry
     */
    public function pushExtension(string $id, string $name, string $property, array $entry): void
    {
        $key = Extensions::id($name);
        $extensions = is_array($this->objects[$id]['extensions'] ?? null) ? $this->objects[$id]['extensions'] : [];
        if (! is_array($extensions[$key] ?? null)) {
            $this->extend($id, $name, []);
            $extensions = is_array($this->objects[$id]['extensions'] ?? null) ? $this->objects[$id]['extensions'] : [];
        }
        $body = is_array($extensions[$key] ?? null) ? $extensions[$key] : [];
        $list = is_array($body[$property] ?? null) ? $body[$property] : [];
        $list[] = $entry;
        $body[$property] = $list;
        $extensions[$key] = $body;
        $this->objects[$id]['extensions'] = $extensions;
    }

    /**
     * @param  array<string, mixed>  $object
     * @return array<string, mixed>
     */
    public function withExtension(array $object, string $name, string $type = 'property-extension'): array
    {
        $this->add(Extensions::definition($name, $this->organisation));
        $extensions = is_array($object['extensions'] ?? null) ? $object['extensions'] : [];
        $extensions[Extensions::id($name)] = ['extension_type' => $type];
        $object['extensions'] = $extensions;

        return $object;
    }

    public static function time(CarbonInterface $at): string
    {
        return CarbonImmutable::instance($at)->utc()->format('Y-m-d\TH:i:s.v\Z');
    }

    /** @return list<string> */
    public function markings(Record $record): array
    {
        return [$this->marking(Markings::tlp($record, $this->incident))];
    }

    public function marking(Tlp $tlp): string
    {
        [$id, $name, $value] = self::MARKINGS[$tlp->value];
        $this->add(Extensions::tlpDefinition());
        $this->add([
            'type' => 'marking-definition',
            'spec_version' => '2.1',
            'id' => $id,
            'created' => '2022-10-01T00:00:00.000Z',
            'name' => $name,
            'extensions' => [Extensions::TLP_2_0 => ['extension_type' => 'property-extension', 'tlp_2_0' => $value]],
        ]);

        return $id;
    }

    /** The identity an object names as its author: the organisation, a person only when a Lead asked, an Agent as a system. */
    public function author(?string $principalId): string
    {
        if ($principalId === null) {
            return $this->organisation;
        }
        if (isset($this->authors[$principalId])) {
            return $this->authors[$principalId];
        }
        $principal = Principal::query()->find($principalId);
        $ref = match (true) {
            $principal === null => $this->organisation,
            $principal->kind === PrincipalKind::Agent => $this->add(self::identity($principal->username, 'system', $principal->created_at)),
            $this->settings->nameIndividuals => $this->add(self::identity($principal->effectiveName() !== '' ? $principal->effectiveName() : $principal->username, 'individual', $principal->created_at)),
            default => $this->organisation,
        };

        return $this->authors[$principalId] = $ref;
    }

    /**
     * The properties every SDO and SRO made from a record carries.
     *
     * @return array<string, mixed>
     */
    public function common(Record $record, string $type, string $id): array
    {
        $labels = $this->labels->for($record);

        return [
            'type' => $type,
            'spec_version' => '2.1',
            'id' => $id,
            'created_by_ref' => $this->author($record->author_id),
            'created' => self::time($record->created_at),
            'modified' => self::time($record->updated_at),
            'object_marking_refs' => $this->markings($record),
            ...($labels === [] ? [] : ['labels' => $labels]),
        ];
    }

    /** Fixes `modified` once every step has touched the objects. */
    public function finish(): void
    {
        foreach ($this->modified as $id => $at) {
            $this->objects[$id]['modified'] = self::time($at);
        }
    }

    /** @return array<string, mixed> */
    private static function identity(string $name, string $class, CarbonInterface $at): array
    {
        return [
            'type' => 'identity',
            'spec_version' => '2.1',
            'id' => Ids::standard('identity', ['name' => $name, 'identity_class' => $class]),
            'created' => self::time($at),
            'modified' => self::time($at),
            'name' => $name,
            'identity_class' => $class,
        ];
    }
}
