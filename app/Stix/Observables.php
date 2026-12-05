<?php

declare(strict_types=1);

namespace App\Stix;

use App\Citations\ClaimType;
use App\Observations\Kind;
use App\Observations\Observation;

/**
 * Observations as STIX objects (ADR 0021): standard observables with deterministic ids where STIX has them, `identity`
 * and `threat-actor` SDOs, and `x-imladris-host` with its Services embedded. Exposures and Verdicts are mapped by their own steps.
 */
final class Observables
{
    /** @var array<string, string> Observation id to the STIX id of the object standing for it (a Service stands as its Host) */
    public array $refs = [];

    /** @var array<string, Observation> Observations mapped, by id */
    public array $mapped = [];

    public function __construct(private readonly Run $run, private readonly Citer $citer) {}

    /** @param iterable<Observation> $observations accepted, live and within the ceiling, with `host` loaded */
    public function map(iterable $observations): void
    {
        $services = [];
        foreach ($observations as $o) {
            if ($o->kind === Kind::Service) {
                $services[] = $o;
            } elseif ($o->kind !== Kind::Exposure) {
                $this->one($o);
            }
        }
        foreach ($services as $service) {
            $host = $service->host_id === null ? null : ($this->refs[$service->host_id] ?? null);
            if ($host === null) {
                continue;
            }
            $claim = $this->citer->claim($service, ClaimType::Observation);
            $details = $service->details;
            $this->run->push($host, 'services', [
                'protocol' => $details['protocol'] ?? null,
                'port' => $details['port'] ?? null,
                'product' => $details['product'] ?? '',
                'product_version' => $details['product_version'] ?? '',
                ...$claim['body'],
            ]);
            $this->refs[$service->id] = $host;
            $this->mapped[$service->id] = $service;
        }
    }

    public function pattern(Observation $o): ?string
    {
        $d = $o->details;
        $text = static fn (string $key): string => is_string($d[$key] ?? null) ? $d[$key] : '';
        $quote = static fn (string $v): string => "'".str_replace(['\\', "'"], ['\\\\', "\\'"], $v)."'";

        return match ($o->kind) {
            Kind::IpAddress => '['.(str_contains($text('address'), ':') ? 'ipv6-addr' : 'ipv4-addr').':value = '.$quote($text('address')).']',
            Kind::Network => '['.(str_contains($text('cidr'), ':') ? 'ipv6-addr' : 'ipv4-addr').':value = '.$quote($text('cidr')).']',
            Kind::DomainName => '[domain-name:value = '.$quote($text('name')).']',
            Kind::File => match (true) {
                $text('sha256') !== '' => "[file:hashes.'SHA-256' = ".$quote($text('sha256')).']',
                $text('name') !== '' => '[file:name = '.$quote($text('name')).']',
                default => null,
            },
            Kind::UserAccount => '[user-account:account_login = '.$quote($text('login')).']',
            Kind::AutonomousSystem => '[autonomous-system:number = '.(is_int($d['number'] ?? null) ? $d['number'] : 0).']',
            Kind::Host => '['.Extensions::HOST.':name = '.$quote($text('name')).']',
            default => null,
        };
    }

    private function one(Observation $o): void
    {
        $d = $o->details;
        $text = static fn (string $key): string => is_string($d[$key] ?? null) ? $d[$key] : '';
        $claim = $this->citer->claim($o, ClaimType::Observation);
        $object = match ($o->kind) {
            Kind::IpAddress => $this->sco(str_contains($text('address'), ':') ? 'ipv6-addr' : 'ipv4-addr', ['value' => $text('address')]),
            Kind::Network => $this->sco(str_contains($text('cidr'), ':') ? 'ipv6-addr' : 'ipv4-addr', ['value' => $text('cidr')]),
            Kind::DomainName => $this->sco('domain-name', ['value' => $text('name')]),
            Kind::UserAccount => $this->sco('user-account', ['account_type' => $text('account_type'), 'account_login' => $text('login')]),
            Kind::File => $this->file($d),
            Kind::AutonomousSystem => $this->autonomousSystem($d),
            Kind::Host => $this->host($o),
            Kind::Identity => $this->identity($o),
            Kind::ThreatActor => $this->threatActor($o),
            Kind::Service, Kind::Exposure => null,
        };
        if ($object === null) {
            return;
        }
        $id = $this->run->add($object);
        $this->run->extend($id, Extensions::CLAIM, $claim['body']);
        $this->refs[$o->id] = $id;
        $this->mapped[$o->id] = $o;
        $this->infrastructure($o, $id);
        if ($o->kind === Kind::File && $o->host_id !== null && isset($this->refs[$o->host_id])) {
            $this->foundOn($o, $id, $this->refs[$o->host_id]);
        }
    }

    /**
     * Only the number identifies an Autonomous System (STIX contributing property); name and RIR describe it.
     *
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private function autonomousSystem(array $d): array
    {
        $number = is_int($d['number'] ?? null) ? $d['number'] : 0;
        $object = $this->sco('autonomous-system', ['number' => $number]);
        foreach (['name', 'rir'] as $property) {
            if (is_string($d[$property] ?? null) && $d[$property] !== '') {
                $object[$property] = $d[$property];
            }
        }

        return $object;
    }

    /** One `infrastructure` per Observation that has types (ADR 0029): no grouping record, so it stands for that one observable. */
    private function infrastructure(Observation $o, string $observableRef): void
    {
        $types = $o->details['infrastructure_types'] ?? null;
        if (! is_array($types) || $types === []) {
            return;
        }
        $id = $this->run->add([
            ...$this->run->common($o, 'infrastructure', Ids::own('infrastructure', $o->id)),
            'name' => $o->name,
            'infrastructure_types' => array_values($types),
        ]);
        $this->run->add([
            ...$this->run->common($o, 'relationship', Ids::own('relationship', "consists-of|{$o->id}")),
            'relationship_type' => 'consists-of',
            'source_ref' => $id,
            'target_ref' => $observableRef,
        ]);
    }

    /**
     * @param  array<string, mixed>  $properties  all of them identify the object
     * @return array<string, mixed>
     */
    private function sco(string $type, array $properties): array
    {
        return ['type' => $type, 'spec_version' => '2.1', 'id' => Ids::standard($type, $properties), ...$properties];
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private function file(array $d): array
    {
        $hashes = [];
        foreach (['sha256' => 'SHA-256', 'sha1' => 'SHA-1', 'md5' => 'MD5'] as $key => $algorithm) {
            if (is_string($d[$key] ?? null) && $d[$key] !== '') {
                $hashes[$algorithm] = $d[$key];
            }
        }
        $path = is_string($d['path'] ?? null) ? $d['path'] : '';
        $name = is_string($d['name'] ?? null) && $d['name'] !== '' ? $d['name'] : ($path === '' ? '' : basename(str_replace('\\', '/', $path)));
        $cut = max((int) strrpos($path, '/'), (int) strrpos($path, '\\'));
        $directory = $cut > 0 ? $this->run->add($this->sco('directory', ['path' => substr($path, 0, $cut)])) : null;
        $properties = array_filter([
            'hashes' => $hashes === [] ? null : $hashes,
            'name' => $name === '' ? null : $name,
            'parent_directory_ref' => $directory,
        ], static fn (mixed $v): bool => $v !== null);
        $object = $this->sco('file', $properties);
        if (is_int($d['size_bytes'] ?? null)) {
            $object['size'] = $d['size_bytes'];
        }

        return $object;
    }

    /** @return array<string, mixed> */
    private function host(Observation $o): array
    {
        $d = $o->details;
        $object = $this->run->withExtension([
            'type' => Extensions::HOST,
            'spec_version' => '2.1',
            'id' => Ids::own(Extensions::HOST, $o->id),
            'object_marking_refs' => $this->run->markings($o),
            'name' => $o->name,
        ], Extensions::HOST, 'new-sco');
        foreach (['os' => 'operating_system', 'host_type' => 'host_type', 'first_seen' => 'first_seen', 'last_seen' => 'last_seen'] as $from => $to) {
            if (is_string($d[$from] ?? null) && $d[$from] !== '') {
                $object[$to] = $d[$from];
            }
        }

        return $object;
    }

    /** @return array<string, mixed> */
    private function identity(Observation $o): array
    {
        $class = is_string($o->details['identity_class'] ?? null) ? $o->details['identity_class'] : 'unspecified';

        return [
            ...$this->run->common($o, 'identity', Ids::standard('identity', ['name' => $o->name, 'identity_class' => $class])),
            'name' => $o->name,
            'identity_class' => $class,
        ];
    }

    /** @return array<string, mixed> */
    private function threatActor(Observation $o): array
    {
        $types = is_array($o->details['threat_actor_types'] ?? null) ? array_values($o->details['threat_actor_types']) : [];

        return [
            ...$this->run->common($o, 'threat-actor', Ids::own('threat-actor', mb_strtolower($o->name))),
            'name' => $o->name,
            ...($types === [] ? [] : ['threat_actor_types' => $types]),
        ];
    }

    private function foundOn(Observation $file, string $fileRef, string $hostRef): void
    {
        $this->run->add([
            ...$this->run->common($file, 'relationship', Ids::own('relationship', "found-on|{$file->id}")),
            'relationship_type' => 'found-on',
            'source_ref' => $fileRef,
            'target_ref' => $hostRef,
        ]);
    }
}
