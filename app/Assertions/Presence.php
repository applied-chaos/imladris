<?php

declare(strict_types=1);

namespace App\Assertions;

/** Whether an Assertion type takes an Entity in a slot (subject or object). */
enum Presence
{
    case Required;
    case Optional;
    case Forbidden;
}
