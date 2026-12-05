<?php

declare(strict_types=1);

namespace App\Observations;

use App\Observations\Kinds\AutonomousSystemKind;
use App\Observations\Kinds\DomainNameKind;
use App\Observations\Kinds\ExposureKind;
use App\Observations\Kinds\FileKind;
use App\Observations\Kinds\HostKind;
use App\Observations\Kinds\IdentityKind;
use App\Observations\Kinds\IpAddressKind;
use App\Observations\Kinds\KindDefinition;
use App\Observations\Kinds\MutexKind;
use App\Observations\Kinds\NetworkKind;
use App\Observations\Kinds\RegistryKeyKind;
use App\Observations\Kinds\ServiceKind;
use App\Observations\Kinds\ThreatActorKind;
use App\Observations\Kinds\UserAccountKind;
use App\Observations\Kinds\X509CertificateKind;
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
    case Mutex = 'mutex';
    case X509Certificate = 'x509_certificate';
    case RegistryKey = 'registry_key';
    case AutonomousSystem = 'autonomous_system';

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
            self::Mutex => 'MX',
            self::X509Certificate => 'XC',
            self::RegistryKey => 'RK',
            self::AutonomousSystem => 'AS',
        };
    }

    public function definition(): KindDefinition
    {
        return match ($this) {
            self::Host => new HostKind,
            self::IpAddress => new IpAddressKind,
            self::DomainName => new DomainNameKind,
            self::Network => new NetworkKind,
            self::Service => new ServiceKind,
            self::File => new FileKind,
            self::UserAccount => new UserAccountKind,
            self::Identity => new IdentityKind,
            self::ThreatActor => new ThreatActorKind,
            self::Exposure => new ExposureKind,
            self::Mutex => new MutexKind,
            self::X509Certificate => new X509CertificateKind,
            self::RegistryKey => new RegistryKeyKind,
            self::AutonomousSystem => new AutonomousSystemKind,
        };
    }
}
