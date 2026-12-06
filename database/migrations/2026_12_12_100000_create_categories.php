<?php

declare(strict_types=1);

use App\Records\RecordColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /** @var array<string, list<string>> subject|kind => names; an empty kind is the Event list */
    private const array SEEDS = [
        'event|' => [
            'reconnaissance', 'resource-development', 'initial-access', 'execution', 'persistence', 'privilege-escalation', 'defense-evasion',
            'credential-access', 'discovery', 'lateral-movement', 'collection', 'command-and-control', 'exfiltration', 'impact',
            'detection', 'containment', 'eradication', 'recovery', 'communication',
        ],
        'observation|host' => ['domain-controller', 'server', 'workstation', 'network-appliance', 'cloud-instance', 'jump-host'],
        'observation|user_account' => ['administrator', 'service-account', 'standard-user', 'shared', 'external'],
        'observation|ip_address' => ['internal', 'external', 'vpn-or-proxy', 'cloud-provider'],
        'observation|file' => ['document', 'executable', 'script', 'archive', 'configuration', 'log'],
    ];

    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table): void {
            RecordColumns::add($table, markings: false, authored: false);
            $table->string('subject', 20);
            $table->string('kind', 40)->nullable();
            $table->string('name', 50);
            $table->boolean('retired')->default(false);
        });
        DB::statement("alter table categories add constraint categories_name_format check (name ~ '^[a-z0-9:-]{1,50}\$')");
        DB::statement("alter table categories add constraint categories_kind_matches_subject check ((subject = 'event') = (kind is null))");
        DB::statement('create unique index categories_live_name on categories (subject, coalesce(kind, \'\'), name) where deleted_at is null');

        $now = now();
        foreach (self::SEEDS as $list => $names) {
            [$subject, $kind] = explode('|', $list);
            foreach ($names as $name) {
                DB::table('categories')->insert([
                    'id' => (string) Str::uuid(), 'version' => 1, 'subject' => $subject, 'kind' => $kind === '' ? null : $kind,
                    'name' => $name, 'retired' => false, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        foreach (['events', 'observations'] as $table) {
            Schema::table($table, function (Blueprint $t): void {
                $t->foreignUuid('category_id')->nullable()->constrained('categories');
            });
        }
    }

    public function down(): void
    {
        foreach (['events', 'observations'] as $table) {
            Schema::table($table, function (Blueprint $t): void {
                $t->dropConstrainedForeignId('category_id');
            });
        }
        Schema::dropIfExists('categories');
    }
};
