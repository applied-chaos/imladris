<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            $table->string('actor_side', 20)->nullable();
            $table->string('basis', 20)->nullable();
            $table->unsignedSmallInteger('confidence')->nullable();
        });
        DB::statement("alter table events add constraint events_actor_side check (actor_side in ('attacker', 'responder', 'other', 'unknown'))");
        DB::statement("alter table events add constraint events_basis check (basis in ('measured', 'inferred', 'assumed', 'owner-stated', 'unresolved'))");
        DB::statement('alter table events add constraint events_confidence check (confidence between 0 and 100)');

        Schema::table('event_links', function (Blueprint $table): void {
            $table->string('role', 20)->default('involved');
        });
        DB::statement("alter table event_links add constraint event_links_role check (role in ('source', 'target', 'involved'))");
    }

    public function down(): void
    {
        Schema::table('event_links', function (Blueprint $table): void {
            $table->dropColumn('role');
        });
        Schema::table('events', function (Blueprint $table): void {
            $table->dropColumn(['actor_side', 'basis', 'confidence']);
        });
    }
};
