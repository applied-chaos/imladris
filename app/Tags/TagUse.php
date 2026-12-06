<?php

declare(strict_types=1);

namespace App\Tags;

use App\Records\Record;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $incident_id
 * @property string $tag_id
 * @property Taggable $taggable_type
 * @property string $taggable_id
 * @property-read Tag|null $tag
 */
final class TagUse extends Record
{
    protected $table = 'tag_uses';

    public ?string $recordCode = null;

    protected function auditIncidentId(): string
    {
        return $this->incident_id;
    }

    protected function auditCode(): ?string
    {
        return $this->recordCode;
    }

    protected function casts(): array
    {
        return [...parent::casts(), 'taggable_type' => Taggable::class];
    }

    /** @return BelongsTo<Tag, $this> */
    public function tag(): BelongsTo
    {
        return $this->belongsTo(Tag::class);
    }
}
