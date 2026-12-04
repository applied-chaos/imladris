<?php

declare(strict_types=1);

namespace App\Auth;

enum RecheckResult
{
    case Current;
    case Refused;
    case Unavailable;
}
