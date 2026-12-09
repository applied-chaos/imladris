<?php

declare(strict_types=1);

namespace App\Evidence;

use Stringable;

/**
 * An Evidence Reference: an exact place inside an Evidence Item, written `bytes:0-99` (zero-based, inclusive), `lines:10-20`
 * (one-based, inclusive) or `record:<id>`. This is the one parser; Observations and Assertions cite places with it.
 */
final readonly class Reference implements Stringable
{
    private function __construct(public ReferenceKind $kind, public int $first, public int $last, public ?string $record) {}

    public static function bytes(int $first, int $last): self
    {
        return new self(ReferenceKind::Bytes, $first, $last, null);
    }

    public static function lines(int $first, int $last): self
    {
        return new self(ReferenceKind::Lines, $first, $last, null);
    }

    public static function record(string $id): self
    {
        return new self(ReferenceKind::Record, 0, 0, $id);
    }

    /** Null when `$text` is not a well-formed reference. */
    public static function parse(string $text): ?self
    {
        if (preg_match('/^(bytes|lines):(\d{1,15})-(\d{1,15})$/', $text, $m) === 1) {
            [$first, $last] = [(int) $m[2], (int) $m[3]];
            $kind = ReferenceKind::from($m[1]);
            if ($first > $last || ($kind === ReferenceKind::Lines && $first < 1)) {
                return null;
            }

            return new self($kind, $first, $last, null);
        }
        if (preg_match('/^record:([A-Za-z0-9._:-]{1,255})$/', $text, $m) === 1) {
            return self::record($m[1]);
        }

        return null;
    }

    public function __toString(): string
    {
        return $this->record !== null ? "record:{$this->record}" : "{$this->kind->value}:{$this->first}-{$this->last}";
    }
}
