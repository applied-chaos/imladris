<?php

declare(strict_types=1);

namespace App\Investigations;

use App\Agents\AgentRun;
use App\Assertions\Assertion;
use App\Models\Principal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * An Investigation's pointer at an Agent Run or an Assertion (head, so it follows the Assertion's current Revision). Rows are never
 * deleted or rewritten except for the one-time unlink; write through `Investigations::link()` and `unlink()`, which audit it.
 *
 * @property string $id
 * @property string $investigation_id
 * @property InvestigationLinkKind $kind
 * @property string|null $agent_run_id
 * @property string|null $assertion_id
 * @property string $author_id
 * @property string|null $written_in_run_id
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $unlinked_at
 * @property string|null $unlinked_by_id
 * @property string|null $unlinked_in_run_id
 * @property-read Principal $author
 * @property-read AgentRun|null $agentRun
 * @property-read Assertion|null $assertion
 */
final class InvestigationLink extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'investigation_links';

    protected $guarded = [];

    protected static function booted(): void
    {
        self::updating(static fn (): never => throw new LogicException('Investigation links change only through Investigations::unlink().'));
        self::deleting(static fn (): never => throw new LogicException('Investigation links are never deleted.'));
    }

    protected function casts(): array
    {
        return ['kind' => InvestigationLinkKind::class, 'created_at' => 'immutable_datetime', 'unlinked_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Principal, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'author_id');
    }

    /** @return BelongsTo<AgentRun, $this> */
    public function agentRun(): BelongsTo
    {
        return $this->belongsTo(AgentRun::class);
    }

    /** @return BelongsTo<Assertion, $this> */
    public function assertion(): BelongsTo
    {
        return $this->belongsTo(Assertion::class);
    }
}
