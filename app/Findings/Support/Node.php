<?php

declare(strict_types=1);

namespace App\Findings\Support;

/** One record in the support graph. */
final readonly class Node
{
    public function __construct(public NodeKind $kind, public string $id) {}

    public function key(): string
    {
        return "{$this->kind->value}:{$this->id}";
    }
}
