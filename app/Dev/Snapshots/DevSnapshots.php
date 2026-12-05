<?php

declare(strict_types=1);

namespace App\Dev\Snapshots;

use App\Incidents\Incident;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

/**
 * Development-only copies of the whole `public` schema, one schema per snapshot (`dev_snap_<id>`), listed in `dev_snapshots.snapshots`.
 * Neither schema exists in production: they are created on demand and every entry point refuses outside APP_ENV=local (ADR 0027).
 */
final class DevSnapshots
{
    private const int KEEP_UNPINNED = 10;

    private const string SEQUENCES = '__sequences';

    public static function enabled(): bool
    {
        return app()->environment('local');
    }

    /** Takes a snapshot before an Import, or does nothing outside local. The label is completed by `relabel()` once the Import has its code. */
    public function beforeImport(Incident $incident): ?Snapshot
    {
        return self::enabled() ? $this->take("before import into {$incident->code}") : null;
    }

    public function relabel(Snapshot $snapshot, string $label): void
    {
        $this->guard();
        DB::update('update dev_snapshots.snapshots set label = ? where id = ?', [$label, $snapshot->id]);
    }

    public function take(string $label, bool $pinned = false): Snapshot
    {
        $this->guard();
        $this->ensureStore();

        return DB::transaction(function () use ($label, $pinned): Snapshot {
            $tables = $this->tables();
            $id = self::int(self::row('insert into dev_snapshots.snapshots (label, pinned, migrations, table_count, row_count) values (?, ?, ?, ?, 0) returning id', [$label, $pinned, $this->fingerprint(), count($tables)]), 'id');
            $schema = self::schemaOf($id);

            DB::statement("create schema {$schema}");
            $rows = 0;
            foreach ($tables as $table) {
                $quoted = self::q($table);
                DB::statement("create table {$schema}.{$quoted} as table public.{$quoted}");
                $rows += self::int(self::row("select count(*) as n from {$schema}.{$quoted}"), 'n');
            }

            DB::statement("create table {$schema}.".self::SEQUENCES.' (name text primary key, last_value bigint not null, is_called boolean not null)');
            foreach ($this->sequences() as $sequence) {
                $row = self::row('select last_value, is_called from public.'.self::q($sequence));
                DB::insert("insert into {$schema}.".self::SEQUENCES.' (name, last_value, is_called) values (?, ?, ?)', [$sequence, self::int($row, 'last_value'), (bool) ($row['is_called'] ?? false)]);
            }
            DB::update('update dev_snapshots.snapshots set row_count = ? where id = ?', [$rows, $id]);

            $this->prune();

            return $this->find($id);
        });
    }

    /** @return list<Snapshot> newest first */
    public function list(): array
    {
        $this->guard();
        $this->ensureStore();

        return array_map(self::hydrate(...), self::rows('select * from dev_snapshots.snapshots order by id desc'));
    }

    public function find(int $id): Snapshot
    {
        $this->guard();
        $this->ensureStore();
        $row = self::row('select * from dev_snapshots.snapshots where id = ?', [$id]);

        return $row === [] ? throw new SnapshotFailed("Snapshot {$id} does not exist.") : self::hydrate($row);
    }

    public function pin(int $id, bool $pinned): void
    {
        $this->find($id);
        DB::update('update dev_snapshots.snapshots set pinned = ? where id = ?', [$pinned, $id]);
    }

    public function delete(int $id): void
    {
        $this->find($id);
        DB::transaction(function () use ($id): void {
            DB::statement('drop schema if exists '.self::schemaOf($id).' cascade');
            DB::delete('delete from dev_snapshots.snapshots where id = ?', [$id]);
        });
    }

    /**
     * Puts every `public` table and sequence back as the snapshot held it, then drops queued jobs and the cache, which describe the replaced state.
     * Valkey sessions and stored objects are left alone.
     */
    public function restore(int $id): void
    {
        $snapshot = $this->find($id);
        $schema = self::schemaOf($id);

        if ($snapshot->migrations !== $this->fingerprint()) {
            throw new SnapshotFailed("Snapshot {$id} was taken at a different migration state; restore refused.");
        }
        $tables = $this->tables();
        $held = array_map(static fn (array $row): string => self::str($row, 'table_name'), self::rows('select table_name from information_schema.tables where table_schema = ? and table_name <> ?', [trim($schema, '"'), self::SEQUENCES]));
        if (array_diff($tables, $held) !== [] || array_diff($held, $tables) !== []) {
            throw new SnapshotFailed("Snapshot {$id} holds a different set of tables; restore refused.");
        }

        DB::transaction(function () use ($schema, $tables): void {
            try {
                DB::statement('set local session_replication_role = replica');
            } catch (QueryException $e) {
                throw new SnapshotFailed('Restore needs a database user that may set session_replication_role (a superuser): '.$e->getMessage(), previous: $e);
            }

            $copy = array_values(array_filter($tables, static fn (string $t): bool => $t !== 'migrations'));
            foreach ($copy as $table) {
                if ($this->columns('public', $table) !== $this->columns(trim($schema, '"'), $table)) {
                    throw new SnapshotFailed("Table {$table} has different columns in the snapshot; restore refused.");
                }
            }
            if ($copy !== []) {
                DB::statement('truncate table '.implode(', ', array_map(static fn (string $t): string => 'public.'.self::q($t), $copy)));
            }
            foreach ($copy as $table) {
                $columns = implode(', ', array_map(self::q(...), $this->columns('public', $table)));
                $quoted = self::q($table);
                DB::statement("insert into public.{$quoted} ({$columns}) overriding system value select {$columns} from {$schema}.{$quoted}");
            }
            foreach (self::rows("select name, last_value, is_called from {$schema}.".self::SEQUENCES) as $row) {
                DB::select('select setval(?, ?, ?)', ['public.'.self::q(self::str($row, 'name')), self::int($row, 'last_value'), (bool) $row['is_called']]);
            }

            DB::statement('set local session_replication_role = origin');
        });

        $this->clearRuntimeState();
    }

    private function guard(): void
    {
        if (! self::enabled()) {
            throw new SnapshotFailed('Dev snapshots only work when APP_ENV is local.');
        }
    }

    private function ensureStore(): void
    {
        DB::statement('create schema if not exists dev_snapshots');
        DB::statement('create table if not exists dev_snapshots.snapshots (
            id integer generated always as identity primary key, label text not null, pinned boolean not null default false,
            created_at timestamptz not null default now(), migrations text not null, table_count integer not null, row_count bigint not null)');
    }

    private function prune(): void
    {
        $stale = self::rows('select id from dev_snapshots.snapshots where not pinned order by id desc offset ?', [self::KEEP_UNPINNED]);
        foreach ($stale as $row) {
            $id = self::int($row, 'id');
            DB::statement('drop schema if exists '.self::schemaOf($id).' cascade');
            DB::delete('delete from dev_snapshots.snapshots where id = ?', [$id]);
        }
    }

    private function clearRuntimeState(): void
    {
        $queues = [];
        $supervisors = config('horizon.defaults');
        foreach (is_array($supervisors) ? $supervisors : [] as $supervisor) {
            foreach (is_array($supervisor) && is_array($supervisor['queue'] ?? null) ? $supervisor['queue'] : [] as $queue) {
                if (is_string($queue)) {
                    $queues[$queue] = true;
                }
            }
        }
        $connection = Queue::connection();
        if (method_exists($connection, 'clear')) {
            foreach (array_keys($queues) as $queue) {
                $connection->clear((string) $queue);
            }
        }
        Cache::flush();
    }

    private function fingerprint(): string
    {
        return self::str(self::row("select md5(coalesce(string_agg(migration || ':' || batch::text, ',' order by id), '')) as f from public.migrations"), 'f');
    }

    /** @return list<string> */
    private function tables(): array
    {
        return array_map(static fn (array $r): string => self::str($r, 'tablename'), self::rows("select tablename from pg_tables where schemaname = 'public' order by tablename"));
    }

    /** @return list<string> */
    private function sequences(): array
    {
        return array_map(static fn (array $r): string => self::str($r, 'sequencename'), self::rows("select sequencename from pg_sequences where schemaname = 'public' order by sequencename"));
    }

    /** @return list<string> writable columns in table order */
    private function columns(string $schema, string $table): array
    {
        return array_map(static fn (array $r): string => self::str($r, 'column_name'), self::rows("select column_name from information_schema.columns where table_schema = ? and table_name = ? and is_generated = 'NEVER' order by ordinal_position", [$schema, $table]));
    }

    /** @param  array<string, mixed>  $row */
    private static function hydrate(array $row): Snapshot
    {
        return new Snapshot(self::int($row, 'id'), self::str($row, 'label'), (bool) $row['pinned'], CarbonImmutable::parse(self::str($row, 'created_at')), self::str($row, 'migrations'), self::int($row, 'table_count'), self::int($row, 'row_count'));
    }

    private static function schemaOf(int $id): string
    {
        return self::q("dev_snap_{$id}");
    }

    private static function q(string $identifier): string
    {
        return '"'.str_replace('"', '""', $identifier).'"';
    }

    /**
     * @param  list<mixed>  $bindings
     * @return list<array<string, mixed>>
     */
    private static function rows(string $sql, array $bindings = []): array
    {
        $rows = [];
        foreach (DB::select($sql, $bindings) as $row) {
            $out = [];
            foreach ((array) $row as $key => $value) {
                $out[(string) $key] = $value;
            }
            $rows[] = $out;
        }

        return $rows;
    }

    /**
     * @param  list<mixed>  $bindings
     * @return array<string, mixed>
     */
    private static function row(string $sql, array $bindings = []): array
    {
        return self::rows($sql, $bindings)[0] ?? [];
    }

    /** @param  array<string, mixed>  $row */
    private static function str(array $row, string $key): string
    {
        $value = $row[$key] ?? null;

        return is_string($value) ? $value : throw new SnapshotFailed("Unexpected {$key} from the database.");
    }

    /** @param  array<string, mixed>  $row */
    private static function int(array $row, string $key): int
    {
        $value = $row[$key] ?? null;

        return is_numeric($value) ? (int) $value : throw new SnapshotFailed("Unexpected {$key} from the database.");
    }
}
