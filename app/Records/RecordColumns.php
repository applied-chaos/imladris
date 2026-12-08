<?php

declare(strict_types=1);

namespace App\Records;

use Illuminate\Database\Schema\Blueprint;

/** The columns every table of `Record` models starts with. */
final class RecordColumns
{
    public static function add(Blueprint $table): void
    {
        $table->uuid('id')->primary();
        $table->unsignedInteger('version')->default(1);
        $table->foreignUuid('author_id')->constrained('principals');
        $table->timestamp('created_at');
        $table->timestamp('updated_at');
        $table->softDeletes();
    }
}
