<?php

declare(strict_types=1);

namespace App\Ocsf;

/** A problem (or warning) found in an event: the JSON pointer inside it, what is wrong and the OCSF attribute it concerns. */
final readonly class OcsfIssue
{
    public function __construct(public string $pointer, public string $message, public string $attribute) {}

    public function text(): string
    {
        return "{$this->message} (OCSF {$this->attribute})";
    }
}
