<?php

declare(strict_types=1);

namespace App\Reports;

use App\Incidents\Incident;
use App\Models\Principal;
use App\References\HasDisplayReference;
use App\References\ReferenceType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * What stakeholders were told (`RPT-n`): an Incident report as of one instant, stored as the JSON and Markdown that were shown, with
 * their digests. Insert-only, by trigger and by model. Write through `PublishedReports::publish()`.
 *
 * @property string $id
 * @property string $incident_id
 * @property CarbonImmutable $as_of
 * @property string $content
 * @property string $markdown
 * @property string $digest
 * @property string $markdown_digest
 * @property string $author_id
 * @property CarbonImmutable $published_at
 * @property-read Incident $incident
 * @property-read Principal $author
 */
final class PublishedReport extends Model
{
    use HasDisplayReference;
    use HasUuids;

    public $timestamps = false;

    protected $table = 'published_reports';

    protected $guarded = [];

    public static function referenceType(): ReferenceType
    {
        return ReferenceType::Report;
    }

    protected static function booted(): void
    {
        self::updating(static fn (): never => throw new LogicException('Published Reports are immutable; publish a new one.'));
        self::deleting(static fn (): never => throw new LogicException('Published Reports are never deleted.'));
    }

    protected function casts(): array
    {
        return ['as_of' => 'immutable_datetime', 'published_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Incident, $this> */
    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class);
    }

    /** @return BelongsTo<Principal, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'author_id');
    }

    /**
     * The Incident's Published Reports, newest first.
     *
     * @return Builder<self>
     */
    public static function newestFirst(Incident $incident): Builder
    {
        return self::query()->with('author')->where('incident_id', $incident->id)->orderByDesc('published_at')->orderByDesc('id');
    }

    /** The Incident's Published Report named by id or `RPT-n`, with its author and Incident loaded; 404 otherwise. */
    public static function inIncident(Incident $incident, string $reference): self
    {
        return self::query()->with(['author', 'incident'])->where('incident_id', $incident->id)->whereIdOrReference($reference)->first() ?? throw new NotFoundHttpException;
    }
}
