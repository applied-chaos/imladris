<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Dev;

use App\Data\DevSnapshotData;
use App\Data\DevSnapshotsData;
use App\Dev\Snapshots\DevSnapshots;
use App\Http\Access\RequiresAdmin;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Local development only: database snapshots and restore (ADR 0027). */
final class DevSnapshotsPageController extends Controller
{
    #[RequiresAdmin]
    public function __invoke(Request $request, DevSnapshots $snapshots): Response
    {
        abort_unless(DevSnapshots::enabled(), 404);

        $notice = $request->session()->get('dev_snapshots.notice');
        $failure = $request->session()->get('dev_snapshots.failure');

        return Inertia::render('Dev/Snapshots', ['snapshots' => new DevSnapshotsData(
            array_map(DevSnapshotData::fromSnapshot(...), $snapshots->list()),
            is_string($notice) ? $notice : null,
            is_string($failure) ? $failure : null,
        )]);
    }
}
