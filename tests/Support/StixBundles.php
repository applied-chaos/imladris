<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Http\UploadedFile;

/** Small STIX 2.1 bundles shaped like MITRE ATT&CK and NVD feeds. */
final class StixBundles
{
    /** @return array<string, mixed> */
    public static function attack(): array
    {
        return ['type' => 'bundle', 'id' => 'bundle--1', 'objects' => [
            [
                'type' => 'attack-pattern', 'id' => 'attack-pattern--1', 'name' => 'Password Spraying',
                'description' => 'Try one password against many accounts.',
                'external_references' => [['source_name' => 'mitre-attack', 'external_id' => 'T1110.003', 'url' => 'https://attack.mitre.org/techniques/T1110/003']],
                'kill_chain_phases' => [['kill_chain_name' => 'mitre-attack', 'phase_name' => 'credential-access']],
                'x_mitre_platforms' => ['Windows', 'Linux'],
            ],
            ['type' => 'attack-pattern', 'id' => 'attack-pattern--2', 'name' => 'Exfiltration to Cloud Storage', 'external_references' => [['source_name' => 'mitre-attack', 'external_id' => 'T1567.002']]],
            ['type' => 'attack-pattern', 'id' => 'attack-pattern--3', 'name' => 'Old technique', 'x_mitre_deprecated' => true, 'external_references' => [['source_name' => 'mitre-attack', 'external_id' => 'T1000']]],
            ['type' => 'attack-pattern', 'id' => 'attack-pattern--4', 'name' => 'No ATT&CK id', 'external_references' => []],
            ['type' => 'intrusion-set', 'id' => 'intrusion-set--1', 'name' => 'Grey Heron', 'aliases' => ['Grey Heron', 'HERON-7'], 'primary_motivation' => 'Financial', 'external_references' => [['source_name' => 'mitre-attack', 'external_id' => 'G9001']]],
            ['type' => 'threat-actor', 'id' => 'threat-actor--1', 'name' => 'Unknown Crew', 'threat_actor_types' => ['crime-syndicate']],
            ['type' => 'vulnerability', 'id' => 'vulnerability--1', 'name' => 'CVE-2020-0796', 'description' => 'SMBv3 compression remote code execution', 'external_references' => [['source_name' => 'cve', 'external_id' => 'CVE-2020-0796']]],
            ['type' => 'relationship', 'id' => 'relationship--1', 'relationship_type' => 'uses', 'source_ref' => 'intrusion-set--1', 'target_ref' => 'attack-pattern--1'],
            ['type' => 'relationship', 'id' => 'relationship--2', 'relationship_type' => 'attributed-to', 'source_ref' => 'threat-actor--1', 'target_ref' => 'intrusion-set--1'],
            ['type' => 'relationship', 'id' => 'relationship--3', 'relationship_type' => 'uses', 'source_ref' => 'attack-pattern--1', 'target_ref' => 'intrusion-set--1'],
            ['type' => 'relationship', 'id' => 'relationship--4', 'relationship_type' => 'related-to', 'source_ref' => 'intrusion-set--1', 'target_ref' => 'attack-pattern--2'],
            ['type' => 'identity', 'id' => 'identity--1', 'name' => 'ignored'],
        ]];
    }

    /** @return list<array<string, mixed>> */
    public static function objects(): array
    {
        /** @var list<array<string, mixed>> $objects */
        $objects = self::attack()['objects'];

        return $objects;
    }

    /**
     * @param  array<string, mixed>  $bundle
     */
    public static function upload(array $bundle, string $name = 'bundle.json'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, json_encode($bundle, JSON_THROW_ON_ERROR));
    }
}
