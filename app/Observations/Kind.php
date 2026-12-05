<?php

declare(strict_types=1);

namespace App\Observations;

use App\Observations\Kinds\KindDefinition;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What an Observation describes. Each kind's fields and rules live in its `KindDefinition`. */
#[TypeScript]
enum Kind: string
{
    case Host = 'host';
    case IpAddress = 'ip_address';
    case DomainName = 'domain_name';
    case Network = 'network';
    case Service = 'service';
    case File = 'file';
    case UserAccount = 'user_account';
    case Identity = 'identity';
    case ThreatActor = 'threat_actor';
    case Exposure = 'exposure';
    case Software = 'software';
    case Mutex = 'mutex';
    case X509Certificate = 'x509_certificate';
    case RegistryKey = 'registry_key';
    case Url = 'url';
    case EmailAddress = 'email_address';
    case EmailMessage = 'email_message';
    case AutonomousSystem = 'autonomous_system';
    case NetworkTraffic = 'network_traffic';
    case Process = 'process';

    /** The two-letter code prefix: HO-001. */
    public function prefix(): string
    {
        return match ($this) {
            self::Host => 'HO',
            self::IpAddress => 'IP',
            self::DomainName => 'DN',
            self::Network => 'NW',
            self::Service => 'SV',
            self::File => 'FI',
            self::UserAccount => 'UA',
            self::Identity => 'ID',
            self::ThreatActor => 'TA',
            self::Exposure => 'EX',
            self::Software => 'SW',
            self::Mutex => 'MX',
            self::X509Certificate => 'XC',
            self::RegistryKey => 'RK',
            self::Url => 'UR',
            self::EmailAddress => 'EA',
            self::EmailMessage => 'EM',
            self::AutonomousSystem => 'AS',
            self::NetworkTraffic => 'NT',
            self::Process => 'PR',
        };
    }

    public function definition(): KindDefinition
    {
        return app(KindDefinitions::class)->for($this);
    }
}
