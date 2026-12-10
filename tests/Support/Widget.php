<?php

declare(strict_types=1);

namespace Tests\Support;

use App\References\HasDisplayReference;
use App\References\ReferenceColumn;
use App\References\ReferenceType;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * @property string $id
 * @property string $name
 *
 * A throwaway model on a throwaway table, standing in for a real record type that uses UUIDv7 keys and display references.
 */
final class Widget extends Model
{
    use HasDisplayReference, HasUuids;

    protected $guarded = [];

    public static function referenceType(): ReferenceType
    {
        return ReferenceType::Incident;
    }

    public static function createTable(): void
    {
        Schema::create('widgets', static function (Blueprint $table): void {
            $table->uuid('id')->primary();
            ReferenceColumn::add($table);
            $table->string('name');
            $table->timestamps();
        });
    }
}
