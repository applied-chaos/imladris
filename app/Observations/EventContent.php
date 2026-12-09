<?php

declare(strict_types=1);

namespace App\Observations;

/** A validated event as canonical JSON text, with its own `time` (epoch milliseconds) if it had one. */
final readonly class EventContent
{
    public function __construct(public string $text, public ?int $time) {}
}
