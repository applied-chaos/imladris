<?php

declare(strict_types=1);

namespace App\Evidence;

/** The bytes of one served Evidence Reference, with the reference as actually served (clamped to the end of the object). */
final readonly class ContentSlice
{
    public function __construct(public string $bytes, public Reference $served, public int $totalSize) {}
}
