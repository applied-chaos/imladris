<?php

declare(strict_types=1);

namespace App\Accounts;

/** The two stored copies; the value is the file name stem under `avatars/{principal id}/`. */
enum AvatarSource: string
{
    case Provider = 'provider';
    case Upload = 'upload';
}
