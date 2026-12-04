<?php

declare(strict_types=1);

namespace App\Auth\Allowlist;

use App\Models\Principal;
use App\Records\Record;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An allowlist entry managed by Admins; system-wide, so it has no Incident (ADR 0025).
 *
 * @property AllowlistKind $kind
 * @property string|null $provider
 * @property string $value
 * @property bool $is_admin
 * @property-read Principal|null $author
 */
final class AllowlistEntry extends Record
{
    protected $table = 'allowlist_entries';

    public function rule(): AllowlistRule
    {
        return new AllowlistRule($this->kind, $this->provider, $this->value, $this->is_admin, $this);
    }

    /** @return BelongsTo<Principal, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'author_id');
    }

    protected function auditIncidentId(): ?string
    {
        return null;
    }

    protected function casts(): array
    {
        return [...parent::casts(), 'kind' => AllowlistKind::class, 'is_admin' => 'boolean'];
    }
}
