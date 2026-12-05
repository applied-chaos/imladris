<?php

declare(strict_types=1);

namespace App\Observations;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The Relationship vocabulary: STIX 2.1 names where one exists (ADR 0008), plus ours. */
#[TypeScript]
enum RelationshipType: string
{
    case ResolvesTo = 'resolves-to';
    case BelongsTo = 'belongs-to';
    case CommunicatesWith = 'communicates-with';
    case AssignedTo = 'assigned-to';
    case FoundOn = 'found-on';
    case InstalledOn = 'installed-on';
    case Owns = 'owns';
    case LoggedOnTo = 'logged-on-to';
    case AuthenticatedAs = 'authenticated-as';
    case MemberOf = 'member-of';
    case Affects = 'affects';
    case AttributedTo = 'attributed-to';
    case Uses = 'uses';
    case Targets = 'targets';
    case Exploits = 'exploits';
    case Compromises = 'compromises';
    case DerivedFrom = 'derived-from';
    case DuplicateOf = 'duplicate-of';
    case RelatedTo = 'related-to';
    case Drops = 'drops';
    case Downloads = 'downloads';
    case Delivers = 'delivers';
    case BeaconsTo = 'beacons-to';
    case ExfiltratesTo = 'exfiltrates-to';
    case VariantOf = 'variant-of';
    case Impersonates = 'impersonates';

    public function description(): string
    {
        return match ($this) {
            self::ResolvesTo => 'A Domain Name resolves to an IP Address (STIX)',
            self::BelongsTo => 'An IP Address or Network belongs to an Autonomous System, an IP Address to a Network, or an Email Address to a User Account (STIX)',
            self::CommunicatesWith => 'Network traffic between two parties (STIX)',
            self::AssignedTo => 'An IP Address is held by a Host during the validity window',
            self::FoundOn => 'A File was found on a Host',
            self::InstalledOn => 'A Software product is installed on a Host',
            self::Owns => 'An Identity owns a User Account or an Email Address (STIX)',
            self::LoggedOnTo => 'A User Account had a session on a Host',
            self::AuthenticatedAs => 'An IP Address or Host authenticated as a User Account',
            self::MemberOf => 'A User Account belongs to a group account, or an IP Address to a Network',
            self::Affects => 'An Exposure affects a Host, Service or Software',
            self::AttributedTo => 'A Threat Actor is attributed to an Identity (STIX)',
            self::Uses => 'A Threat Actor uses a File, Software, Host or Email Address, such as its tooling or infrastructure (STIX)',
            self::Targets => 'A Threat Actor targets an Identity, Host or Network (STIX)',
            self::Exploits => 'A Threat Actor, File or Software exploits an Exposure (STIX)',
            self::Compromises => 'A Threat Actor or File compromises a Host or User Account (STIX)',
            self::DerivedFrom => 'One record was derived from another of the same kind (STIX)',
            self::DuplicateOf => 'Both records describe the same thing (STIX); recorded by Merge',
            self::RelatedTo => 'Any record is related to any other (STIX)',
            self::Drops => 'A File drops another File (STIX)',
            self::Downloads => 'A File downloads another File (STIX)',
            self::Delivers => 'A File delivers another File, or an Email Message a File (STIX)',
            self::BeaconsTo => 'A File or Host beacons to an IP Address or Domain Name, command and control (STIX)',
            self::ExfiltratesTo => 'A Host exfiltrates data to an IP Address or Domain Name (STIX)',
            self::VariantOf => 'A File is a variant of another File (STIX)',
            self::Impersonates => 'A Domain Name or Email Address impersonates an Identity (STIX)',
        };
    }

    /**
     * The (source, target) kinds this type may join; null means any pair.
     *
     * @return list<array{0: Kind, 1: Kind}>|null
     */
    public function pairs(): ?array
    {
        return match ($this) {
            self::ResolvesTo => [[Kind::DomainName, Kind::IpAddress], [Kind::DomainName, Kind::DomainName]],
            self::BelongsTo => [[Kind::IpAddress, Kind::Network], [Kind::IpAddress, Kind::AutonomousSystem], [Kind::Network, Kind::AutonomousSystem], [Kind::EmailAddress, Kind::UserAccount]],
            self::CommunicatesWith => [[Kind::Host, Kind::Host], [Kind::Host, Kind::IpAddress], [Kind::Host, Kind::DomainName], [Kind::IpAddress, Kind::IpAddress], [Kind::Process, Kind::IpAddress], [Kind::Process, Kind::DomainName]],
            self::AssignedTo => [[Kind::IpAddress, Kind::Host]],
            self::FoundOn => [[Kind::File, Kind::Host]],
            self::InstalledOn => [[Kind::Software, Kind::Host]],
            self::Owns => [[Kind::Identity, Kind::UserAccount], [Kind::Identity, Kind::EmailAddress]],
            self::LoggedOnTo => [[Kind::UserAccount, Kind::Host]],
            self::AuthenticatedAs => [[Kind::IpAddress, Kind::UserAccount], [Kind::Host, Kind::UserAccount]],
            self::MemberOf => [[Kind::UserAccount, Kind::UserAccount], [Kind::IpAddress, Kind::Network]],
            self::Affects => [[Kind::Exposure, Kind::Host], [Kind::Exposure, Kind::Service], [Kind::Exposure, Kind::Software]],
            self::AttributedTo => [[Kind::ThreatActor, Kind::Identity]],
            self::Uses => [[Kind::ThreatActor, Kind::File], [Kind::ThreatActor, Kind::Software], [Kind::ThreatActor, Kind::Host], [Kind::ThreatActor, Kind::IpAddress], [Kind::ThreatActor, Kind::DomainName], [Kind::ThreatActor, Kind::EmailAddress]],
            self::Targets => [[Kind::ThreatActor, Kind::Identity], [Kind::ThreatActor, Kind::Host], [Kind::ThreatActor, Kind::Network]],
            self::Exploits => [[Kind::ThreatActor, Kind::Exposure], [Kind::File, Kind::Exposure], [Kind::Software, Kind::Exposure]],
            self::Compromises => [[Kind::ThreatActor, Kind::Host], [Kind::ThreatActor, Kind::UserAccount], [Kind::File, Kind::Host], [Kind::File, Kind::UserAccount], [Kind::ThreatActor, Kind::IpAddress], [Kind::ThreatActor, Kind::DomainName], [Kind::File, Kind::IpAddress], [Kind::File, Kind::DomainName]],
            self::DerivedFrom, self::DuplicateOf => array_map(static fn (Kind $k): array => [$k, $k], Kind::cases()),
            self::Drops, self::Downloads => [[Kind::File, Kind::File], [Kind::Process, Kind::File]],
            self::VariantOf => [[Kind::File, Kind::File]],
            self::Delivers => [[Kind::File, Kind::File], [Kind::EmailMessage, Kind::File]],
            self::BeaconsTo => [[Kind::File, Kind::IpAddress], [Kind::File, Kind::DomainName], [Kind::Host, Kind::IpAddress], [Kind::Host, Kind::DomainName]],
            self::ExfiltratesTo => [[Kind::Host, Kind::IpAddress], [Kind::Host, Kind::DomainName]],
            self::Impersonates => [[Kind::DomainName, Kind::Identity], [Kind::EmailAddress, Kind::Identity]],
            self::RelatedTo => null,
        };
    }

    public function allows(Kind $source, Kind $target): bool
    {
        $pairs = $this->pairs();

        return $pairs === null || in_array([$source, $target], $pairs, true);
    }
}
