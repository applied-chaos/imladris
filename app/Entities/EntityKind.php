<?php

declare(strict_types=1);

namespace App\Entities;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What an Entity is (PRD §4 data model). */
#[TypeScript]
enum EntityKind: string
{
    case Server = 'server';
    case Application = 'application';
    case Account = 'account';
    case Ip = 'ip';
    case Domain = 'domain';
    case Process = 'process';
    case File = 'file';
    case Dataset = 'dataset';
    case Actor = 'actor';
}
