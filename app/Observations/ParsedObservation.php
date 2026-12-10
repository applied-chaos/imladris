<?php

declare(strict_types=1);

namespace App\Observations;

/** The outcome of parsing one submitted item: a `Submission`, or the problems as `JSON pointer => messages`. */
final readonly class ParsedObservation
{
    /** @param array<string, list<string>> $errors */
    private function __construct(public ?Submission $submission, public array $errors) {}

    public static function ok(Submission $submission): self
    {
        return new self($submission, []);
    }

    /** @param array<string, list<string>> $errors */
    public static function failed(array $errors): self
    {
        return new self(null, $errors);
    }
}
