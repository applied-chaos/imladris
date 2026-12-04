<?php

declare(strict_types=1);

namespace App\Health;

enum CheckStatus: string
{
    case Ok = 'ok';
    case Failing = 'failing';
}
