<?php

declare(strict_types=1);

namespace App\Models;

enum PrincipalKind: string
{
    case Human = 'human';
    case Agent = 'agent';
}
