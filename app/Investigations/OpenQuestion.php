<?php

declare(strict_types=1);

namespace App\Investigations;

use App\Models\Principal;
use App\Records\Record;
use App\References\HasDisplayReference;
use App\References\ReferenceType;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Something an Investigation has yet to find out (glossary: Open Question). Raised by a person or an Agent, answered or
 * dropped later; every change is versioned and audited (`author_id` is whoever changed it last).
 *
 * @property string $incident_id
 * @property string $investigation_id
 * @property string $question
 * @property OpenQuestionStatus $status
 * @property string|null $answer
 * @property string $raised_by_id
 * @property string|null $raised_in_run_id
 * @property-read Principal $raisedBy
 * @property-read Investigation $investigation
 */
final class OpenQuestion extends Record
{
    use HasDisplayReference;

    public static function referenceType(): ReferenceType
    {
        return ReferenceType::OpenQuestion;
    }

    protected $table = 'open_questions';

    protected function casts(): array
    {
        return [...parent::casts(), 'status' => OpenQuestionStatus::class];
    }

    /** @return BelongsTo<Investigation, $this> */
    public function investigation(): BelongsTo
    {
        return $this->belongsTo(Investigation::class);
    }

    /** @return BelongsTo<Principal, $this> */
    public function raisedBy(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'raised_by_id');
    }

    /** The Investigation's Open Question by id; 404 otherwise. */
    public static function inInvestigation(Investigation $investigation, string $id): self
    {
        return self::query()->where('investigation_id', $investigation->id)->whereIdOrReference($id)->first() ?? throw new NotFoundHttpException;
    }
}
