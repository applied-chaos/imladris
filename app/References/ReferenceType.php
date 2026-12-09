<?php

declare(strict_types=1);

namespace App\References;

/** The per-type prefix of a display reference (`INC-1`). Add a case when a new record type gets references. */
enum ReferenceType: string
{
    case Incident = 'INC';
    case Evidence = 'EVD';
    case Observation = 'OBS';
    case Assertion = 'AST';
    case Entity = 'ENT';
    case Action = 'ACT';
    case Investigation = 'INV';
    case Report = 'RPT';
    case Vulnerability = 'VUL';
    case VulnerabilityInstance = 'VIN';
    case AgentRun = 'RUN';
    case RoleGrant = 'GRT';
    case Purge = 'PRG';
    case ClockSkewCorrection = 'CSC';
    case OpenQuestion = 'QST';
    case AllowlistEntry = 'ALW';
}
