<?php

declare(strict_types=1);

namespace App\Auth\Allowlist;

use App\Models\Principal;
use App\Records\Record;
use App\References\HasDisplayReference;
use App\References\ReferenceType;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @property AllowlistKind $kind
 * @property string|null $provider
 * @property string $value
 * @property bool $is_admin
 * @property-read Principal|null $author
 */
final class AllowlistEntry extends Record
{
    use HasDisplayReference;

    protected $table = 'allowlist_entries';

    public static function referenceType(): ReferenceType
    {
        return ReferenceType::AllowlistEntry;
    }

    public function rule(): AllowlistRule
    {
        return new AllowlistRule($this->kind, $this->provider, $this->value, $this->is_admin, $this);
    }

    /** @return BelongsTo<Principal, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'author_id');
    }

    protected function casts(): array
    {
        return [...parent::casts(), 'kind' => AllowlistKind::class, 'is_admin' => 'boolean'];
    }

    /** Adds an entry; throws `UniqueConstraintViolationException` when a live one already says the same. */
    public static function add(AllowlistKind $kind, ?string $provider, string $value, bool $isAdmin, Principal $author): self
    {
        return self::query()->create(['kind' => $kind, 'provider' => $provider, 'value' => $value, 'is_admin' => $isAdmin, 'author_id' => $author->id]);
    }

    /** The live entry by id; 404 otherwise. */
    public static function named(string $id): self
    {
        return self::query()->whereIdOrReference($id)->first() ?? throw new NotFoundHttpException;
    }
}
