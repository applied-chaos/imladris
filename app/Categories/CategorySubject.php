<?php

declare(strict_types=1);

namespace App\Categories;

enum CategorySubject: string
{
    case Event = 'event';
    case Observation = 'observation';
}
