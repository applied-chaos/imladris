<?php

declare(strict_types=1);

namespace App\Data;

use App\Evidence\CustodyAction;
use App\Evidence\CustodyEntry;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class CustodyEntryData extends Data
{
    public function __construct(
        public int $number,
        public string $occurred_at,
        public CustodyAction $action,
        public string $by,
        public string $detail,
        public bool $hash_verified,
    ) {}

    /** Only the action, time and hash flag: who acted and what the entry says could name content. */
    public function withoutDetail(): self
    {
        return new self($this->number, $this->occurred_at, $this->action, '', '', $this->hash_verified);
    }

    public static function fromEntry(CustodyEntry $entry, int $number): self
    {
        $by = $entry->by;

        return new self(
            $number,
            $entry->occurred_at->toIso8601String(),
            $entry->action,
            $by === null ? 'system' : $by->username,
            $entry->detail,
            $entry->hash_verified,
        );
    }
}
