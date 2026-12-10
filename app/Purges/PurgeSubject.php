<?php

declare(strict_types=1);

namespace App\Purges;

use App\References\ReferenceType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What an Administrator may Purge (ADR 0048). */
#[TypeScript]
enum PurgeSubject: string
{
    case Incident = 'incident';
    case EvidenceItem = 'evidence_item';
    case Observation = 'observation';

    public static function forReference(ReferenceType $type): ?self
    {
        return match ($type) {
            ReferenceType::Incident => self::Incident,
            ReferenceType::Evidence => self::EvidenceItem,
            ReferenceType::Observation => self::Observation,
            ReferenceType::Assertion, ReferenceType::Entity, ReferenceType::Action, ReferenceType::Investigation, ReferenceType::Report,
            ReferenceType::Vulnerability, ReferenceType::VulnerabilityInstance, ReferenceType::AgentRun, ReferenceType::RoleGrant,
            ReferenceType::Purge, ReferenceType::ClockSkewCorrection, ReferenceType::OpenQuestion, ReferenceType::AllowlistEntry => null,
        };
    }
}
