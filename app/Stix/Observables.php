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
    /** The language tag shape STIX 2.1 accepts; free text such as "C" is not a language and is left out. */
    private const string LANGUAGE = '/^([a-z]{2}(-[A-Z]{2})?(-[a-z]{4})?(-[A-Z]{2}|[0-9]{3})?(-[a-z0-9]{5,8}|[0-9][a-z0-9]{3})*(-[a-z0-9]{1,8})*|[a-z]{3})$/';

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
            Kind::Host => $this->host($o),
            Kind::Identity => $this->identity($o),
            Kind::ThreatActor => $this->threatActor($o),
            Kind::Software => $this->software($o),
            Kind::Service, Kind::Exposure => null,
        };
        if ($object === null) {
            return;
        }
        $id = $this->run->add($object);
        $this->run->extend($id, Extensions::CLAIM, $claim['body']);
        $this->refs[$o->id] = $id;
        $this->mapped[$o->id] = $o;
        if ($o->kind === Kind::File && $o->host_id !== null && isset($this->refs[$o->host_id])) {
            $this->foundOn($o, $id, $this->refs[$o->host_id]);
        }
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
    private function software(Observation $o): array
    {
        $d = $o->details;
        $text = static fn (string $key): string => is_string($d[$key] ?? null) ? $d[$key] : '';
        $languages = is_array($d['languages'] ?? null) ? array_values(array_filter($d['languages'], static fn (mixed $l): bool => is_string($l) && preg_match(self::LANGUAGE, $l) === 1)) : [];
        $identifying = array_filter([
            'name' => $text('name'),
            'cpe' => $text('cpe'),
            'swid' => $text('swid'),
            'vendor' => $text('vendor'),
            'version' => $text('product_version'),
        ], static fn (string $v): bool => $v !== '');

        return [...$this->sco('software', $identifying), ...($languages === [] ? [] : ['languages' => $languages])];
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
