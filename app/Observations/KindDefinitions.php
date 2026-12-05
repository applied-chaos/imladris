<?php

declare(strict_types=1);

namespace App\Observations;

use App\Observations\Kinds\AutonomousSystemKind;
use App\Observations\Kinds\DomainNameKind;
use App\Observations\Kinds\EmailAddressKind;
use App\Observations\Kinds\EmailMessageKind;
use App\Observations\Kinds\ExposureKind;
use App\Observations\Kinds\FileKind;
use App\Observations\Kinds\HostKind;
use App\Observations\Kinds\IdentityKind;
use App\Observations\Kinds\IpAddressKind;
use App\Observations\Kinds\KindDefinition;
use App\Observations\Kinds\MutexKind;
use App\Observations\Kinds\NetworkKind;
use App\Observations\Kinds\NetworkTrafficKind;
use App\Observations\Kinds\ProcessKind;
use App\Observations\Kinds\RegistryKeyKind;
use App\Observations\Kinds\ServiceKind;
use App\Observations\Kinds\SoftwareKind;
use App\Observations\Kinds\ThreatActorKind;
use App\Observations\Kinds\UrlKind;
use App\Observations\Kinds\UserAccountKind;
use App\Observations\Kinds\X509CertificateKind;

final class KindDefinitions
{
    /** @var array<string, KindDefinition> */
    private array $replaced = [];

    public function for(Kind $kind): KindDefinition
    {
        return $this->replaced[$kind->value] ?? match ($kind) {
            Kind::Host => new HostKind,
            Kind::IpAddress => new IpAddressKind,
            Kind::DomainName => new DomainNameKind,
            Kind::Network => new NetworkKind,
            Kind::Service => new ServiceKind,
            Kind::File => new FileKind,
            Kind::UserAccount => new UserAccountKind,
            Kind::Identity => new IdentityKind,
            Kind::ThreatActor => new ThreatActorKind,
            Kind::Exposure => new ExposureKind,
            Kind::Software => new SoftwareKind,
            Kind::Mutex => new MutexKind,
            Kind::NetworkTraffic => new NetworkTrafficKind,
            Kind::X509Certificate => new X509CertificateKind,
            Kind::RegistryKey => new RegistryKeyKind,
            Kind::Url => new UrlKind,
            Kind::EmailAddress => new EmailAddressKind,
            Kind::EmailMessage => new EmailMessageKind,
            Kind::AutonomousSystem => new AutonomousSystemKind,
            Kind::Process => new ProcessKind,
        };
    }

    public function replace(Kind $kind, KindDefinition $definition): void
    {
        $this->replaced[$kind->value] = $definition;
    }
}
