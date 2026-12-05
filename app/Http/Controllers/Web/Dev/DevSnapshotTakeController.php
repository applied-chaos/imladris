<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Dev;

use App\Dev\Snapshots\DevSnapshots;
use App\Dev\Snapshots\SnapshotFailed;
use App\Http\Access\RequiresAdmin;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class DevSnapshotTakeController extends Controller
{
    #[RequiresAdmin]
    public function __invoke(Request $request, DevSnapshots $snapshots): RedirectResponse
    {
        abort_unless(DevSnapshots::enabled(), 404);

        try {
            $label = trim($request->string('label')->toString());
            $snapshot = $snapshots->take($label === '' ? 'manual' : $label, $request->boolean('pinned'));
            $notice = "Snapshot {$snapshot->id} taken.";
        } catch (SnapshotFailed $e) {
            return redirect()->route('dev.snapshots')->with('dev_snapshots.failure', $e->getMessage());
        }

        return redirect()->route('dev.snapshots')->with('dev_snapshots.notice', $notice);
    }
}
