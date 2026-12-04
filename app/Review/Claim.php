<?php

declare(strict_types=1);

namespace App\Review;

use App\Findings\Support\Node;
use App\Models\Principal;
use App\Records\Record;
use App\Records\ReviewState;
use Carbon\CarbonImmutable;

/** One reviewable record seen the same way whatever its kind. */
final readonly class Claim
{
    public function __construct(
        public ReviewKind $kind,
        public Record $record,
        public string $code,
        public ReviewState $state,
        public ?int $confidence,
        public Principal $author,
    ) {}

    public static function of(ReviewKind $kind, Record $record): self
    {
        $code = $record->getAttribute('code');
        $state = $record->getAttribute('review_state');
        $confidence = $record->getAttribute('confidence');
        $author = $record->getRelationValue('author');
        assert(is_string($code) && $state instanceof ReviewState && $author instanceof Principal);

        return new self($kind, $record, $code, $state, is_int($confidence) ? $confidence : null, $author);
    }

    public function node(): Node
    {
        return new Node($this->kind->nodeKind(), $this->record->id);
    }

    public function proposedAt(): CarbonImmutable
    {
        return $this->record->created_at ?? CarbonImmutable::now();
    }
}
