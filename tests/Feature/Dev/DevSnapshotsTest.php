<?php

declare(strict_types=1);

use App\Dev\Snapshots\DevSnapshots;
use App\Dev\Snapshots\SnapshotFailed;
use App\Models\Principal;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\PendingCommand;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Api;
use Tests\Support\Bundles;
use Tests\Support\ObservationScene;
use Tests\Support\Web;

use function Pest\Laravel\artisan;
use function Pest\Laravel\get;

function goLocal(): void
{
    app()->detectEnvironment(static fn (): string => 'local');
    Route::middleware('web')->group(base_path('routes/dev.php'));
    Route::getRoutes()->refreshNameLookups();
}

/** @param array<string, mixed> $args */
function cmd(string $name, array $args = []): PendingCommand
{
    $command = artisan($name, $args);
    assert($command instanceof PendingCommand);

    return $command;
}

function count_of(string $table): int
{
    return DB::table($table)->count();
}

function lastAuditSequence(): int
{
    $value = DB::table('audit_log')->max('sequence');

    return is_numeric($value) ? (int) $value : 0;
}

function snapshots(): DevSnapshots
{
    return app(DevSnapshots::class);
}

it('restores rows added or removed since the snapshot, including append-only tables', function (): void {
    goLocal();
    $s = ObservationScene::make();
    ObservationScene::evidence('EV-001');
    $s->analyst->post('/api/incidents/INC-0001/observations', ['kind' => 'host', 'name' => 'fs-01'])->assertCreated();
    $counts = ['audit_log' => count_of('audit_log'), 'evidence' => count_of('evidence'), 'observations' => count_of('observations'), 'incidents' => count_of('incidents')];
    $snapshot = snapshots()->take('before changes');

    $s->analyst->post('/api/incidents/INC-0001/observations', ['kind' => 'host', 'name' => 'fs-02'])->assertCreated();
    $afterChange = lastAuditSequence();
    ObservationScene::evidence('EV-002');
    DB::table('observations')->where('natural_key', 'like', '%fs-01%')->delete();
    $s->lead->post('/api/incidents', ['title' => 'Second'])->assertCreated();

    snapshots()->restore($snapshot->id);

    expect(['audit_log' => count_of('audit_log'), 'evidence' => count_of('evidence'), 'observations' => count_of('observations'), 'incidents' => count_of('incidents')])->toBe($counts)
        ->and(DB::table('observations')->where('name', 'fs-02')->exists())->toBeFalse();

    $s->analyst->post('/api/incidents/INC-0001/observations', ['kind' => 'host', 'name' => 'fs-02'])->assertCreated();
    expect(lastAuditSequence())->toBe($afterChange)
        ->and(DB::scalar("select current_setting('session_replication_role')"))->toBe('origin');
});

it('refuses to restore across a different migration state or table set', function (): void {
    goLocal();
    $snapshot = snapshots()->take('x');
    DB::table('migrations')->insert(['migration' => '2099_01_01_000000_later', 'batch' => 999]);

    expect(fn () => snapshots()->restore($snapshot->id))->toThrow(SnapshotFailed::class, 'migration state');

    DB::table('migrations')->where('migration', '2099_01_01_000000_later')->delete();
    DB::statement('create table extra_table (id int)');

    expect(fn () => snapshots()->restore($snapshot->id))->toThrow(SnapshotFailed::class, 'set of tables');
});

it('keeps the newest ten unpinned snapshots and every pinned one', function (): void {
    goLocal();
    $pinned = snapshots()->take('keeper', pinned: true);
    foreach (range(1, 12) as $n) {
        snapshots()->take("auto {$n}");
    }

    $labels = array_map(static fn ($s): string => $s->label, snapshots()->list());

    expect($labels)->toHaveCount(11)->and($labels)->toContain('keeper', 'auto 12', 'auto 3')->and($labels)->not->toContain('auto 2')
        ->and(DB::scalar('select to_regnamespace(?)', ['dev_snap_'.($pinned->id + 1)]))->toBeNull();
});

it('pins, unpins and deletes a snapshot with its schema', function (): void {
    goLocal();
    $snapshot = snapshots()->take('one');

    snapshots()->pin($snapshot->id, true);
    expect(snapshots()->find($snapshot->id)->pinned)->toBeTrue();

    snapshots()->delete($snapshot->id);
    expect(snapshots()->list())->toBe([])
        ->and(DB::scalar('select to_regnamespace(?)', ["dev_snap_{$snapshot->id}"]))->toBeNull();
});

it('takes a snapshot before an Import but not for a replay', function (): void {
    goLocal();
    $s = ObservationScene::make();
    $bundle = Bundles::make([Bundles::host('h1', 'fs-01')]);

    Bundles::push($s->analyst, $bundle)->assertCreated();
    Bundles::push($s->analyst, $bundle)->assertOk()->assertJsonPath('already_imported', true);

    $list = snapshots()->list();
    expect($list)->toHaveCount(1)->and($list[0]->label)->toBe('before IM-001 into INC-0001');

    snapshots()->restore($list[0]->id);
    expect(count_of('imports'))->toBe(0)->and(DB::table('observations')->where('name', 'fs-01')->exists())->toBeFalse();
});

it('leaves no snapshot behind when an inline Import is refused', function (): void {
    goLocal();
    $s = ObservationScene::make();

    Bundles::push($s->analyst, Bundles::make([Bundles::host('h1', 'fs-01')], version: '9.9'))->assertUnprocessable();

    expect(snapshots()->list())->toBe([]);
});

it('does nothing outside the local environment', function (): void {
    $s = ObservationScene::make();
    Bundles::push($s->analyst, Bundles::make([Bundles::host('h1', 'fs-01')]))->assertCreated();

    expect(DB::scalar('select to_regnamespace(?)', ['dev_snapshots']))->toBeNull()
        ->and(fn () => snapshots()->take('x'))->toThrow(SnapshotFailed::class, 'APP_ENV');
    cmd('dev:snapshot')->assertFailed();
    cmd('dev:snapshot:list')->assertFailed();
    cmd('dev:restore', ['id' => 1, '--force' => true])->assertFailed();
    cmd('dev:snapshot:delete', ['id' => 1])->assertFailed();

    $admin = Principal::factory()->admin()->create();
    Web::as($admin)->get('/dev/snapshots')->assertNotFound();
});

it('serves the snapshot page to Admins only', function (): void {
    goLocal();
    $lead = Principal::factory()->create();
    $admin = Principal::factory()->admin()->create();
    $snapshot = snapshots()->take('page');

    get('/dev/snapshots')->assertRedirect('/login');
    Web::as($lead)->get('/dev/snapshots')->assertForbidden();
    Web::as($lead)->withoutMiddleware(PreventRequestForgery::class)->post("/dev/snapshots/{$snapshot->id}/restore")->assertForbidden();
    Web::as($admin)->get('/dev/snapshots')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Dev/Snapshots')->where('snapshots.snapshots.0.label', 'page')->where('snapshots.notice', null));
});

it('takes, pins, restores and deletes from the page with a flash message', function (): void {
    goLocal();
    $admin = Principal::factory()->admin()->create();
    $web = Web::as($admin)->withoutMiddleware(PreventRequestForgery::class);

    $web->post('/dev/snapshots', ['label' => 'from page', 'pinned' => true])->assertRedirect('/dev/snapshots')->assertSessionHas('dev_snapshots.notice');
    $id = snapshots()->list()[0]->id;
    expect(snapshots()->find($id)->pinned)->toBeTrue();

    $web->post("/dev/snapshots/{$id}/pin", ['pinned' => false])->assertRedirect('/dev/snapshots');
    expect(snapshots()->find($id)->pinned)->toBeFalse();

    DB::table('migrations')->insert(['migration' => '2099_01_01_000000_later', 'batch' => 999]);
    $web->post("/dev/snapshots/{$id}/restore")->assertRedirect('/dev/snapshots')->assertSessionHas('dev_snapshots.failure');
    DB::table('migrations')->where('migration', '2099_01_01_000000_later')->delete();

    $web->post("/dev/snapshots/{$id}/restore")->assertRedirect('/dev/snapshots')->assertSessionHas('dev_snapshots.notice', "Restored snapshot {$id}.");
    $web->delete("/dev/snapshots/{$id}")->assertRedirect('/dev/snapshots');
    expect(snapshots()->list())->toBe([]);
});

it('drives snapshots from artisan', function (): void {
    goLocal();
    $api = Api::as(Principal::factory()->create(['username' => 'lead']));

    cmd('dev:snapshot', ['label' => 'cli', '--pin' => true])->assertSuccessful();
    $id = snapshots()->list()[0]->id;
    $api->post('/api/incidents', ['title' => 'Later'])->assertCreated();
    cmd('dev:snapshot:list')->assertSuccessful();
    cmd('dev:restore', ['id' => $id, '--force' => true])->assertSuccessful();
    expect(count_of('incidents'))->toBe(0);
    cmd('dev:restore', ['id' => 9999, '--force' => true])->assertFailed();
    cmd('dev:snapshot:delete', ['id' => $id])->assertSuccessful();
    expect(snapshots()->list())->toBe([]);
});
