<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Account;

use App\Accounts\Avatars;
use App\Http\Controllers\Controller;
use App\Models\Principal;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Serves a stored avatar to signed-in sessions. The URL names the content hash, so it never goes stale. */
final class AvatarController extends Controller
{
    public function __invoke(Avatars $avatars, string $principal, string $hash): Response
    {
        $owner = Principal::query()->find($principal);
        $source = $owner === null ? null : $avatars->sourceFor($owner, $hash);
        if ($owner === null || $source === null) {
            throw new NotFoundHttpException;
        }
        $path = $avatars->path($owner, $source);
        if (! Storage::exists($path)) {
            throw new NotFoundHttpException;
        }

        return response(Storage::get($path), 200, [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, max-age=31536000, immutable',
            'ETag' => '"'.$hash.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
