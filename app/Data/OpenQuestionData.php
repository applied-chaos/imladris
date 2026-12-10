<?php

declare(strict_types=1);

namespace App\Data;

use App\Investigations\OpenQuestion;
use App\Investigations\OpenQuestionStatus;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** An Open Question of an Investigation. `version` is what a change names (409 `version.stale` when it has moved on). */
#[TypeScript]
final class OpenQuestionData extends Data
{
    public function __construct(
        public string $id,
        public string $reference,
        public string $investigation_id,
        public string $question,
        public OpenQuestionStatus $status,
        public ?string $answer,
        public string $raised_by,
        public ?string $raised_in_run,
        public int $version,
        public string $created_at,
        public string $updated_at,
    ) {}

    /** The question must have `raisedBy` loaded. */
    public static function fromQuestion(OpenQuestion $question): self
    {
        return new self(
            $question->id,
            $question->reference,
            $question->investigation_id,
            $question->question,
            $question->status,
            $question->answer,
            $question->raisedBy->username,
            $question->raised_in_run_id,
            $question->version,
            $question->created_at->toIso8601String(),
            $question->updated_at->toIso8601String(),
        );
    }
}
