<?php

declare(strict_types=1);

namespace App\References;

use Illuminate\Database\Schema\Blueprint;

/** Migration helper: adds the database-assigned, unique `reference_number` that `HasDisplayReference` turns into `INC-1`. */
final class ReferenceColumn
{
    public static function add(Blueprint $table): void
    {
        $table->unsignedBigInteger('reference_number')->generatedAs()->always()->unique();
    }
}
