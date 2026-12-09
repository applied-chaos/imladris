<?php

declare(strict_types=1);

namespace App\Assertions;

use App\Agents\AgentRun;
use App\Models\Principal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * An Assessment: a judgement of one Assertion Revision's confidence with rationale, author and method (Glossary). Insert-only; the
 * latest on a Revision is the one in force. Write through `Assertions::assess()` or with a proposal or revision.
 *
 * @property string $id
 * @property string $assertion_id
 * @property string $assertion_revision_id
 * @property Confidence $confidence
 * @property string $rationale
 * @property AssessmentMethod $method
 * @property string $author_id
 * @property string|null $agent_run_id
 * @property CarbonImmutable $recorded_at
 * @property-read Principal $author
 */
final class AssessmentRecord extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'assessments';

    protected $guarded = [];

    protected static function booted(): void
    {
        self::updating(static fn (): never => throw new LogicException('Assessments are immutable; record a new one.'));
        self::deleting(static fn (): never => throw new LogicException('Assessments are never deleted.'));
    }

    protected function casts(): array
    {
        return ['confidence' => Confidence::class, 'method' => AssessmentMethod::class, 'recorded_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Principal, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'author_id');
    }

    /** @return BelongsTo<AgentRun, $this> */
    public function agentRun(): BelongsTo
    {
        return $this->belongsTo(AgentRun::class, 'agent_run_id');
    }
}
