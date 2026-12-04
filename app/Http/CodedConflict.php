<?php

declare(strict_types=1);

namespace App\Http;

use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

/** A 409 that names the records involved in `codes`, so clients never parse them out of the message. */
final class CodedConflict extends ConflictHttpException
{
    /** @param  list<string>  $codes */
    public function __construct(string $message, public readonly array $codes, ?Throwable $previous = null)
    {
        parent::__construct($message, $previous);
    }
}
