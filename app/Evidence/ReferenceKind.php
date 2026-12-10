<?php

declare(strict_types=1);

namespace App\Evidence;

enum ReferenceKind: string
{
    case Bytes = 'bytes';
    case Lines = 'lines';
    case Record = 'record';
}
