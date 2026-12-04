<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Auth\Allowlist\Allowlist;
use App\Auth\Allowlist\AllowlistEntry;
use App\Data\AllowlistData;
use App\Data\AllowlistEntryData;
use App\Data\StaleAllowlistEntry;
use App\Http\Access\RequiresAdmin;
use App\Http\Requests\AddAllowlistEntryRequest;
use App\Http\Requests\UpdateAllowlistEntryRequest;
use App\Http\Requests\VersionRequest;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\ValidationException;

/** Who may sign in (ADR 0025). Environment entries are listed but cannot be changed here. */
final class AllowlistController extends Controller
{
    public function __construct(private readonly Allowlist $allowlist) {}

    /**
     * The sign-in allowlist (Admin only): environment entries first, then the entries Admins added.
     */
    #[Response(200, 'The allowlist', type: 'AllowlistData')]
    #[Response(403, 'Requires an Admin')]
    #[RequiresAdmin]
    public function index(): AllowlistData
    {
        return $this->allowlist->data();
    }

    /**
     * Add an entry (Admin only): an email (matches only an email the provider verified) or a username.
     * A username with no `provider` matches the primary provider only. Values are stored lower case.
     */
    #[Response(201, 'The entry', type: 'AllowlistEntryData')]
    #[Response(403, 'Requires an Admin')]
    #[RequiresAdmin]
    public function store(AddAllowlistEntryRequest $request): JsonResponse
    {
        try {
            $entry = AllowlistEntry::query()->create([
                'kind' => $request->kind(),
                'provider' => $request->provider(),
                'value' => $request->value(),
                'is_admin' => $request->boolean('is_admin'),
                'author_id' => $this->principal($request)->id,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['value' => 'That entry is already on the allowlist.']);
        }

        return response()->json(self::entry($entry), 201);
    }

    /**
     * Set or clear an entry's Admin flag (Admin only). Send the `version` you read.
     */
    #[Response(200, 'The entry', type: 'AllowlistEntryData')]
    #[Response(409, 'Stale version; the body carries the current entry', type: StaleAllowlistEntry::class)]
    #[Response(403, 'Requires an Admin')]
    #[RequiresAdmin]
    public function update(UpdateAllowlistEntryRequest $request, string $entry): AllowlistEntryData
    {
        $changed = self::find($entry)->change($request->integer('version'), ['is_admin' => $request->boolean('is_admin')], $this->principal($request));

        return self::entry($changed);
    }

    /**
     * Remove an entry (Admin only); it stays in the audit log. Send `?version=`. Sessions and tokens of
     * people it let in end at their next recheck, within 15 minutes.
     */
    #[Response(204, 'Removed')]
    #[Response(409, 'Stale version; the body carries the current entry', type: StaleAllowlistEntry::class)]
    #[Response(403, 'Requires an Admin')]
    #[RequiresAdmin]
    public function destroy(VersionRequest $request, string $entry): HttpResponse
    {
        self::find($entry)->tombstone($request->integer('version'), $this->principal($request));

        return response()->noContent();
    }

    private static function find(string $id): AllowlistEntry
    {
        return AllowlistEntry::query()->whereKey($id)->firstOr(static fn () => abort(404));
    }

    public static function entry(AllowlistEntry $entry): AllowlistEntryData
    {
        return AllowlistEntryData::fromRule($entry->load('author')->rule());
    }
}
