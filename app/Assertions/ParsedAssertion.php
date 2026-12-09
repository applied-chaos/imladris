<?php

declare(strict_types=1);

namespace App\Assertions;

/** The outcome of parsing a proposal or revision body: the typed content, or the problems as `JSON pointer => messages`. */
final readonly class ParsedAssertion
{
    /** @param array<string, list<string>> $errors */
    private function __construct(
        public ?AssertionPayload $payload,
        public ?NewAssessment $assessment,
        public ?string $reason,
        public ?string $basedOn,
        public array $errors,
    ) {}

    public static function ok(AssertionPayload $payload, ?NewAssessment $assessment, ?string $reason, ?string $basedOn): self
    {
        return new self($payload, $assessment, $reason, $basedOn, []);
    }

    /** @param array<string, list<string>> $errors */
    public static function failed(array $errors): self
    {
        return new self(null, null, null, null, $errors);
    }
}
