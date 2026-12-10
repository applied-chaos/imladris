<?php

declare(strict_types=1);

namespace App\Records;

use App\Models\Principal;
use App\Support\Scalar;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * The base of every audited, versioned record; callers set `author_id` before saving, as every write is audited.
 *
 * @property string $id
 * @property int $version
 * @property string|null $author_id
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
abstract class Record extends Model
{
    use HasUuids, SoftDeletes;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::deleting(static function (): never {
            throw new LogicException('Records are never deleted; tombstone them with Record::tombstone().');
        });

        static::creating(static function (self $record): void {
            $record->version = 1;
        });

        static::updating(static function (self $record): void {
            $stored = $record->getOriginal('version');
            assert(is_int($stored));
            $record->version = $stored + 1;
        });

        static::created(static fn (self $record) => $record->audit(AuditAction::Created, null, $record->getAttributes()));

        static::updated(static function (self $record): void {
            $tombstoned = $record->wasChanged('deleted_at') && $record->deleted_at !== null;
            $record->audit($tombstoned ? AuditAction::Deleted : AuditAction::Updated, $record->getRawOriginal(), $record->getAttributes());
        });
    }

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }

    /**
     * Applies changes if `$expectedVersion` is still the stored version and returns the fresh record.
     *
     * @param  array<string, mixed>  $changes
     *
     * @throws StaleRecord
     * @throws UniqueConstraintViolationException
     */
    public function change(int $expectedVersion, array $changes, Principal $author): static
    {
        return DB::transaction(function () use ($expectedVersion, $changes, $author): static {
            $stored = static::query()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            if ($stored->version !== $expectedVersion) {
                throw new StaleRecord($stored);
            }

            $stored->forceFill([...$changes, 'author_id' => $author->id])->save();

            return $stored;
        });
    }

    /** @throws StaleRecord */
    public function tombstone(int $expectedVersion, Principal $author): static
    {
        return $this->change($expectedVersion, ['deleted_at' => Date::now()], $author);
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    private function audit(AuditAction $action, ?array $before, ?array $after): void
    {
        if ($this->author_id === null) {
            throw new LogicException(static::class.' was saved without an Author.');
        }

        AuditTrail::append(AuditEntity::from($this->getTable()), Scalar::string($this->getKey()), $action, $this->author_id, $before, $after);
    }
}
