<?php

declare(strict_types=1);

use App\Timeline\EventTitle;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            $table->string('title', 200)->nullable()->after('kind');
            $table->text('description')->default('')->change();
        });

        // The query builder skips Record auditing on purpose: a backfill is not an edit.
        DB::table('events')->whereNull('title')->chunkById(500, function ($events): void {
            foreach ($events as $event) {
                $description = $event->description;
                DB::table('events')->where('id', $event->id)->update(['title' => EventTitle::derive(is_string($description) ? $description : '')]);
            }
        }, 'id');

        Schema::table('events', function (Blueprint $table): void {
            $table->string('title', 200)->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            $table->dropColumn('title');
        });
    }
};
