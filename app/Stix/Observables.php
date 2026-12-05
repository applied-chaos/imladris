<?php

declare(strict_types=1);

namespace App\Stix;

use App\Citations\ClaimType;
use App\Indicators\StixPattern;
use App\Observations\Kind;
use App\Observations\Observation;
use Carbon\CarbonImmutable;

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
        $flows = [];
        $messages = [];
        $processes = [];
        foreach ($observations as $o) {
            if ($o->kind === Kind::Service) {
                $services[] = $o;
            } elseif ($o->kind === Kind::NetworkTraffic) {
                $flows[] = $o;
            } elseif ($o->kind === Kind::EmailMessage) {
                $messages[] = $o;
            } elseif ($o->kind === Kind::Process) {
                $processes[$o->id] = $o;
            } elseif ($o->kind !== Kind::Exposure) {
                $this->one($o);
            }
        }
        foreach ($this->parentsFirst($processes) as $process) {
            $this->one($process);
        }
        foreach ($flows as $flow) {
            $this->flow($flow);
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
        foreach ($messages as $message) {
            $this->emailMessage($message);
        }
    }

    /** The STIX pattern a Malicious Verdict on this Observation yields, in canonical form (ADR 0033). */
    public function pattern(Observation $o): ?string
    {
        $raw = $this->rawPattern($o);

        return $raw === null ? null : StixPattern::canonical($raw);
    }

    private function rawPattern(Observation $o): ?string
    {
        $d = $o->details;
        $text = static fn (string $key): string => is_string($d[$key] ?? null) ? $d[$key] : '';
        $quote = static fn (string $v): string => "'".str_replace(['\\', "'"], ['\\\\', "\\'"], $v)."'";

        return match ($o->kind) {
            Kind::IpAddress => '['.(str_contains($text('address'), ':') ? 'ipv6-addr' : 'ipv4-addr').':value = '.$quote($text('address')).']',
            Kind::Network => '['.(str_contains($text('cidr'), ':') ? 'ipv6-addr' : 'ipv4-addr').':value = '.$quote($text('cidr')).']',
            Kind::DomainName => '[domain-name:value = '.$quote($text('name')).']',
            Kind::File => $this->filePattern($d, $quote),
            Kind::UserAccount => '[user-account:account_login = '.$quote($text('login')).']',
            Kind::AutonomousSystem => '[autonomous-system:number = '.(is_int($d['number'] ?? null) ? $d['number'] : 0).']',
            Kind::Host => '['.Extensions::HOST.':name = '.$quote($text('name')).']',
            Kind::Url => '[url:value = '.$quote($text('value')).']',
            Kind::Mutex => '[mutex:name = '.$quote($text('name')).']',
            Kind::EmailAddress => '[email-addr:value = '.$quote($text('value')).']',
            Kind::RegistryKey => '[windows-registry-key:key = '.$quote($text('key')).($text('value_name') === '' ? '' : ' AND windows-registry-key:values[*].name = '.$quote($text('value_name'))).']',
            Kind::Process => $text('command_line') === '' ? null : '[process:command_line = '.$quote($text('command_line')).']',
            Kind::X509Certificate => "[x509-certificate:hashes.'SHA-256' = ".$quote($text('sha256')).']',
            default => null,
        };
    }

    /**
     * Every hash held, as an OR group (any one identifies the file); a name only when there is no hash.
     *
     * @param  array<string, mixed>  $d
     * @param  callable(string): string  $quote
     */
    private function filePattern(array $d, callable $quote): ?string
    {
        $terms = [];
        foreach (['sha256' => "'SHA-256'", 'sha1' => "'SHA-1'", 'md5' => 'MD5'] as $key => $path) {
            if (is_string($d[$key] ?? null) && $d[$key] !== '') {
                $terms[] = "file:hashes.{$path} = ".$quote($d[$key]);
            }
        }
        if ($terms === [] && is_string($d['name'] ?? null) && $d['name'] !== '') {
            $terms[] = 'file:name = '.$quote($d['name']);
        }

        return $terms === [] ? null : '['.implode(' OR ', $terms).']';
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
            Kind::UserAccount => $this->userAccount($d),
            Kind::Url => $this->sco('url', ['value' => $text('value')]),
            Kind::Mutex => $this->sco('mutex', ['name' => $text('name')]),
            Kind::X509Certificate => $this->certificate($d),
            Kind::EmailAddress => $this->sco('email-addr', ['value' => $text('value')], self::present(['display_name' => $d['display_name'] ?? null])),
            Kind::RegistryKey => $this->registryKey($d),
            Kind::File => $this->file($d),
            Kind::AutonomousSystem => $this->autonomousSystem($d),
            Kind::Process => $this->process($o),
            Kind::Host => $this->host($o),
            Kind::Identity => $this->identity($o),
            Kind::ThreatActor => $this->threatActor($o),
            Kind::Software => $this->software($o),
            Kind::Service, Kind::Exposure, Kind::NetworkTraffic, Kind::EmailMessage => null,
        };
        if ($object === null) {
            return;
        }
        $id = $this->run->add($object);
        $this->run->extend($id, Extensions::CLAIM, $claim['body']);
        $processFacts = $o->kind === Kind::Process ? self::present(['process_guid' => $d['process_guid'] ?? null, 'integrity_level' => $d['integrity_level'] ?? null]) : [];
        if ($processFacts !== []) {
            $this->run->extend($id, Extensions::PROCESS, $processFacts);
        }
        $this->refs[$o->id] = $id;
        $this->mapped[$o->id] = $o;
        $this->infrastructure($o, $id);
        if (in_array($o->kind, [Kind::File, Kind::Mutex, Kind::RegistryKey, Kind::Process], true) && $o->host_id !== null && isset($this->refs[$o->host_id])) {
            $this->foundOn($o, $id, $this->refs[$o->host_id]);
        }
    }

    /**
     * Mapped after the other observables so its ends have STIX ids. An end that does not leave is dropped; a flow with
     * neither end cannot be expressed (STIX needs `src_ref` or `dst_ref`) and is counted as omitted.
     */
    private function flow(Observation $o): void
    {
        $d = $o->details;
        $ids = $o->referenceIds();
        $src = is_string($ids['src'] ?? null) ? ($this->refs[$ids['src']] ?? null) : null;
        $dst = is_string($ids['dst'] ?? null) ? ($this->refs[$ids['dst']] ?? null) : null;
        if ($src === null && $dst === null) {
            $this->run->omittedAboveCeiling++;

            return;
        }
        $protocols = is_array($d['protocols'] ?? null) ? array_values(array_filter($d['protocols'], is_string(...))) : [];
        $identity = self::present([
            'start' => $d['start'] ?? null,
            'end' => $d['end'] ?? null,
            'src_ref' => $src,
            'dst_ref' => $dst,
            'src_port' => $d['src_port'] ?? null,
            'dst_port' => $d['dst_port'] ?? null,
            'protocols' => $protocols === [] ? null : $protocols,
        ]);
        $object = $this->sco('network-traffic', $identity, self::present([
            'src_byte_count' => $d['bytes_out'] ?? null,
            'dst_byte_count' => $d['bytes_in'] ?? null,
            'x_imladris_packets' => $d['packets'] ?? null,
        ]));
        $id = $this->run->add($object);
        $this->run->extend($id, Extensions::CLAIM, $this->citer->claim($o, ClaimType::Observation)['body']);
        $this->refs[$o->id] = $id;
        $this->mapped[$o->id] = $o;
    }

    /**
     * @param  array<string, Observation>  $processes
     * @return list<Observation>
     */
    private function parentsFirst(array $processes): array
    {
        $ordered = [];
        $state = [];
        $visit = function (Observation $o) use (&$visit, &$ordered, &$state, $processes): void {
            if (isset($state[$o->id])) {
                return;
            }
            $state[$o->id] = true;
            $parent = $o->referenceIds()['parent'] ?? null;
            if (is_string($parent) && isset($processes[$parent])) {
                $visit($processes[$parent]);
            }
            $ordered[] = $o;
        };
        foreach ($processes as $o) {
            $visit($o);
        }

        return $ordered;
    }

    /** @return array<string, mixed> */
    private function process(Observation $o): array
    {
        $d = $o->details;
        $ids = $o->referenceIds();
        $ref = fn (string $field): ?string => is_string($ids[$field] ?? null) ? ($this->refs[$ids[$field]] ?? null) : null;
        $pid = is_int($d['pid'] ?? null) ? $d['pid'] : null;
        $object = self::present([
            'type' => 'process',
            'spec_version' => '2.1',
            'id' => Ids::own('process', $o->id),
            'pid' => $pid,
            'created_time' => $d['created_time'] ?? null,
            'cwd' => $d['cwd'] ?? null,
            'command_line' => $d['command_line'] ?? null,
            'image_ref' => $ref('image'),
            'creator_user_ref' => $ref('user'),
            'parent_ref' => $ref('parent'),
        ]);

        return $object;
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
     * @param  array<string, mixed>  $properties  the ones STIX names as contributing to the id
     * @param  array<string, mixed>  $others  carried on the object without changing its id
     * @return array<string, mixed>
     */
    private function sco(string $type, array $properties, array $others = []): array
    {
        return ['type' => $type, 'spec_version' => '2.1', 'id' => Ids::standard($type, $properties), ...$properties, ...$others];
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private function userAccount(array $d): array
    {
        return $this->sco('user-account', self::present([
            'account_type' => $d['account_type'] ?? null,
            'user_id' => $d['user_id'] ?? null,
            'account_login' => $d['login'] ?? null,
        ]), self::present([
            'display_name' => $d['display_name'] ?? null,
            'is_privileged' => $d['is_privileged'] ?? null,
            'is_service_account' => $d['is_service_account'] ?? null,
            'account_created' => $d['account_created'] ?? null,
            'account_last_login' => $d['account_last_login'] ?? null,
        ]));
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private function certificate(array $d): array
    {
        $names = is_array($d['subject_alternative_names'] ?? null) ? array_values(array_filter($d['subject_alternative_names'], is_string(...))) : [];

        return $this->sco('x509-certificate', self::present([
            'hashes' => self::present(['SHA-256' => $d['sha256'] ?? null]),
        ]), self::present([
            'hashes' => self::present(['SHA-256' => $d['sha256'] ?? null, 'SHA-1' => $d['sha1'] ?? null]),
            'serial_number' => $d['serial_number'] ?? null,
            'subject' => $d['subject'] ?? null,
            'issuer' => $d['issuer'] ?? null,
            'validity_not_before' => $d['not_before'] ?? null,
            'validity_not_after' => $d['not_after'] ?? null,
            'x509_v3_extensions' => $names === [] ? null : ['subject_alternative_name' => implode(', ', $names)],
        ]));
    }

    /** Written after addresses and Files so references resolve; a message with no from address or message id is omitted and counted. */
    private function emailMessage(Observation $o): void
    {
        $d = $o->details;
        $references = $o->referenceIds();
        $one = fn (string $field): ?string => is_string($references[$field] ?? null) ? ($this->refs[$references[$field]] ?? null) : null;
        $many = function (string $field) use ($references): array {
            $out = [];
            foreach (is_array($references[$field] ?? null) ? $references[$field] : [] as $id) {
                if (isset($this->refs[$id])) {
                    $out[] = $this->refs[$id];
                }
            }

            return $out;
        };
        $messageId = is_string($d['message_id'] ?? null) ? $d['message_id'] : null;
        $from = $one('from');
        if ($from === null && $messageId === null) {
            $this->run->omittedAboveCeiling++;

            return;
        }

        $parts = [];
        foreach (is_array($references['attachments'] ?? null) ? $references['attachments'] : [] as $attachment) {
            $ref = $this->refs[$attachment] ?? null;
            if ($ref === null) {
                continue;
            }
            $mime = $this->mapped[$attachment]->details['mime_type'] ?? null;
            $parts[] = self::present(['content_type' => $mime, 'content_disposition' => 'attachment', 'body_raw_ref' => $ref]);
        }
        $lines = is_array($d['received_lines'] ?? null) ? array_values($d['received_lines']) : [];
        $object = [
            'type' => 'email-message',
            'spec_version' => '2.1',
            'id' => Ids::own('email-message', $o->id),
            'is_multipart' => $parts !== [],
            ...self::present([
                'from_ref' => $from,
                'sender_ref' => $one('sender'),
                'to_refs' => $many('to'),
                'cc_refs' => $many('cc'),
                'bcc_refs' => $many('bcc'),
                'message_id' => $messageId,
                'subject' => $d['subject'] ?? null,
                'date' => $d['date'] ?? null,
                'received_lines' => $lines,
                'body_multipart' => $parts,
            ]),
        ];
        $id = $this->run->add($object);
        $this->run->extend($id, Extensions::CLAIM, $this->citer->claim($o, ClaimType::Observation)['body']);
        $this->refs[$o->id] = $id;
        $this->mapped[$o->id] = $o;
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private function registryKey(array $d): array
    {
        $entry = self::present(['name' => $d['value_name'] ?? null, 'data' => $d['value_data'] ?? null, 'data_type' => $d['data_type'] ?? null]);
        $hasValue = $entry !== [];
        if ($hasValue) {
            $entry = ['name' => is_string($d['value_name'] ?? null) ? $d['value_name'] : '', ...$entry];
        }

        return $this->sco('windows-registry-key', self::present([
            'key' => $d['key'] ?? null,
            'values' => $hasValue ? [$entry] : null,
        ]), self::present(['modified_time' => $d['modified_time'] ?? null]));
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function present(array $values): array
    {
        return array_filter($values, static fn (mixed $v): bool => $v !== null && $v !== '' && $v !== []);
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
        $others = [];
        foreach (['size' => 'size_bytes', 'ctime' => 'ctime', 'mtime' => 'mtime', 'atime' => 'atime', 'mime_type' => 'mime_type'] as $to => $from) {
            if (($d[$from] ?? null) !== null && $d[$from] !== '') {
                $others[$to] = $d[$from];
            }
        }
        $pe = $this->portableExecutable($d, $name);
        if ($pe !== null) {
            $properties['extensions'] = ['windows-pebinary-ext' => $pe];
        }

        return $this->sco('file', $properties, $others);
    }

    /**
     * STIX requires `pe_type` and we never record it, so it follows the file name: only an unambiguous .dll or .sys
     * says otherwise than `exe`.
     *
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>|null
     */
    private function portableExecutable(array $d, string $name): ?array
    {
        $imphash = $d['imphash'] ?? null;
        $compiled = $d['compile_time'] ?? null;
        if (! is_string($imphash) && ! is_string($compiled)) {
            return null;
        }
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        return array_filter([
            'pe_type' => $extension === 'dll' ? 'dll' : ($extension === 'sys' ? 'sys' : 'exe'),
            'imphash' => $imphash,
            'time_date_stamp' => is_string($compiled) ? CarbonImmutable::parse($compiled)->utc()->format('Y-m-d\TH:i:s\Z') : null, // the PE header holds whole seconds and the schema refuses a fraction
        ], static fn (mixed $v): bool => $v !== null);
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
        $macs = is_array($d['mac_addresses'] ?? null) ? array_values($d['mac_addresses']) : [];
        if ($macs !== []) {
            $object['mac_addresses'] = $macs;
        }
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
