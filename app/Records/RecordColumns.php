<?php

declare(strict_types=1);

namespace App\Records;

use Illuminate\Database\Schema\Blueprint;

/** The columns every table of `Record` models starts with. */
final class RecordColumns
{
    /**
     * @param  bool  $markings  add the optional TLP/PAP overrides
     * @param  bool  $authored  false only for rows the system itself seeds
     */
    public static function add(Blueprint $table, bool $markings = true, bool $authored = true): void
    {
        $table->uuid('id')->primary();
        $table->unsignedInteger('version')->default(1);
        $table->foreignUuid('author_id')->nullable(! $authored)->constrained('principals');
        if ($markings) {
            $table->string('tlp')->nullable();
            $table->string('pap')->nullable();
        }
        $table->timestamp('created_at');
        $table->timestamp('updated_at');
        $table->softDeletes();
    }
}
