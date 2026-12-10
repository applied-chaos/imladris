<?php

declare(strict_types=1);

namespace App\Ocsf;

/** What checking one event against the pinned schema found. `class` is null when the class could not be determined. */
final readonly class EventReport
{
    /**
     * @param  list<OcsfIssue>  $errors
     * @param  list<OcsfIssue>  $warnings
     */
    public function __construct(public ?OcsfClass $class, public array $errors, public array $warnings) {}

    public function valid(): bool
    {
        return $this->errors === [];
    }
}
