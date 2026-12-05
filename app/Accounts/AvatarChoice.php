<?php

declare(strict_types=1);

namespace App\Accounts;

enum AvatarChoice: string
{
    case Provider = 'provider';
    case Upload = 'upload';
    case None = 'none';
}
