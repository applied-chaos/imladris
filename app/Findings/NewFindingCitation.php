<?php

declare(strict_types=1);

namespace App\Findings;

use App\Citations\NewCitation;
use App\Citations\Stance;

/** A Citation a Finding makes: a code (EV-, RL-, FD-) and what it points at inside that record. */
final readonly class NewFindingCitation
{
    public function __construct(
        public string $target,
        public ?string $sha256 = null,
        public Stance $stance = Stance::Supports,
        public string $locator = '',
        public string $excerpt = '',
    ) {}

    /** @param array<mixed> $input */
    public static function fromInput(array $input): self
    {
        $cite = NewCitation::fromInput(['evidence' => $input['target'] ?? '', ...$input]);

        return new self($cite->evidence, $cite->sha256, $cite->stance, $cite->locator, $cite->excerpt);
    }

    /** @return array<string, array<int, mixed>> */
    public static function rules(string $prefix = ''): array
    {
        $prefixes = ['EV', ...array_map(static fn (CitationTarget $t): string => $t->prefix(), CitationTarget::cases())];
        usort($prefixes, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        $rules = NewCitation::rules($prefix);
        unset($rules["{$prefix}evidence"]);

        return ["{$prefix}target" => ['required', 'string', 'regex:/^('.implode('|', $prefixes).')-\d+$/'], ...$rules];
    }

    public function citationTarget(): ?CitationTarget
    {
        foreach (CitationTarget::cases() as $case) {
            if (str_starts_with($this->target, $case->prefix().'-')) {
                return $case;
            }
        }

        return null;
    }

    public function asEvidenceCitation(): NewCitation
    {
        return new NewCitation($this->target, $this->sha256, $this->stance, $this->locator, $this->excerpt);
    }
}
