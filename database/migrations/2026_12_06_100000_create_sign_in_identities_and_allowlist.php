<?php

declare(strict_types=1);

use App\Records\RecordColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('principal_identities', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('principal_id')->constrained('principals');
            $table->string('provider');
            $table->string('subject');
            $table->string('username');
            $table->string('email')->nullable();
            $table->boolean('email_verified')->default(false);
            $table->boolean('admin_claim')->default(false);
            $table->text('refresh_token')->nullable();
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');

            $table->unique(['provider', 'subject']);
            $table->index('principal_id');
        });
        DB::statement('create index principal_identities_verified_email on principal_identities (lower(email)) where email_verified');

        // Every existing person signed in through the one OIDC provider; dev-login rows keep their own provider.
        DB::statement(<<<'SQL'
            insert into principal_identities (id, principal_id, provider, subject, username, refresh_token, created_at, updated_at)
            select gen_random_uuid(), id, case when issuer = 'dev' then 'dev' else 'oidc' end, subject, username, oidc_refresh_token, created_at, updated_at
            from principals where kind = 'human' and subject is not null
            SQL);

        Schema::table('principals', function (Blueprint $table): void {
            $table->dropUnique(['issuer', 'subject']);
            $table->dropColumn(['issuer', 'subject', 'oidc_refresh_token']);
        });

        Schema::create('allowlist_entries', function (Blueprint $table): void {
            RecordColumns::add($table, markings: false);
            $table->string('kind');
            $table->string('provider')->nullable();
            $table->string('value');
            $table->boolean('is_admin')->default(false);
        });
        DB::statement("alter table allowlist_entries add constraint allowlist_entries_kind check (kind in ('email', 'username'))");
        DB::statement('alter table allowlist_entries add constraint allowlist_entries_lower check (value = lower(value) and (provider is null or provider = lower(provider)))');
        DB::statement("alter table allowlist_entries add constraint allowlist_entries_email_unqualified check (kind = 'username' or provider is null)");
        DB::statement("create unique index allowlist_entries_live_unique on allowlist_entries (kind, coalesce(provider, ''), value) where deleted_at is null");
    }

    public function down(): void
    {
        Schema::dropIfExists('allowlist_entries');
        Schema::table('principals', function (Blueprint $table): void {
            $table->string('issuer')->nullable();
            $table->string('subject')->nullable();
            $table->text('oidc_refresh_token')->nullable();
            $table->unique(['issuer', 'subject']);
        });
        DB::statement(<<<'SQL'
            update principals p set issuer = case when i.provider = 'dev' then 'dev' else ? end, subject = i.subject, oidc_refresh_token = i.refresh_token
            from principal_identities i where i.principal_id = p.id and i.provider in ('oidc', 'dev')
            SQL, [is_string($issuer = config('oidc.issuer')) ? rtrim($issuer, '/') : null]);
        Schema::dropIfExists('principal_identities');
    }
};
