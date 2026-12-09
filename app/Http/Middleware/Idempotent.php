<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Api\ApiException;
use App\Http\Api\IdempotencyKey;
use App\Models\Principal;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Alias `idempotent` (`idempotent:required` makes the header mandatory; it is always mandatory for Agents). A write with an `Idempotency-Key` header runs once per
 * (Principal, key): a repeat with the same request returns the stored response (`Idempotent-Replayed: true`), a repeat with a
 * different request is 409 `idempotency.conflict`, a repeat while the first is running is 409 `idempotency.in_progress`.
 * Only a completed 2xx is stored; a refusal or error runs again on retry, and a reservation unfinished after LEASE_SECONDS
 * (the process died) is taken over.
 */
final class Idempotent
{
    public const int LEASE_SECONDS = 60;

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next, string $mode = 'optional'): Response
    {
        $principal = $request->user();
        if ($request->isMethodSafe() || ! $principal instanceof Principal) {
            return $next($request);
        }

        $key = $request->header('Idempotency-Key');
        if (! is_string($key) || $key === '') {
            if ($mode === 'required' || $principal->isAgent()) {
                throw new ApiException(422, 'idempotency.required', 'Send an Idempotency-Key header with every write.', ['Idempotency-Key' => ['The Idempotency-Key header is required.']]);
            }

            return $next($request);
        }
        if (mb_strlen($key) > 255) {
            throw new ApiException(422, 'idempotency.invalid', 'Idempotency-Key is at most 255 characters.');
        }

        $hash = self::hash($request);
        $id = $this->reserve($principal, $key, $hash);
        if ($id === null) {
            $this->expireAbandoned($principal, $key);
            $id = $this->reserve($principal, $key, $hash);
        }
        if ($id === null) {
            return $this->replay($principal, $key, $hash);
        }
        $stored = IdempotencyKey::query()->findOrFail($id);

        try {
            $response = $next($request);
        } catch (\Throwable $e) {
            $stored->delete();
            throw $e;
        }

        if (! $response->isSuccessful()) {
            $stored->delete();

            return $response;
        }
        $stored->forceFill([
            'status' => $response->getStatusCode(),
            'response_body' => $response->getContent() ?: null,
            'response_content_type' => $response->headers->get('Content-Type'),
        ])->save();

        return $response;
    }

    private function reserve(Principal $principal, string $key, string $hash): ?string
    {
        $id = Str::uuid7()->toString();
        $reserved = IdempotencyKey::query()->insertOrIgnore([
            'id' => $id, 'principal_id' => $principal->id, 'key' => $key, 'request_hash' => $hash, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $reserved === 0 ? null : $id;
    }

    private function expireAbandoned(Principal $principal, string $key): void
    {
        IdempotencyKey::query()->where('principal_id', $principal->id)->where('key', $key)->whereNull('status')
            ->where('created_at', '<', now()->subSeconds(self::LEASE_SECONDS))->delete();
    }

    private function replay(Principal $principal, string $key, string $hash): Response
    {
        $stored = IdempotencyKey::query()->where('principal_id', $principal->id)->where('key', $key)->first();
        if ($stored === null) {
            throw new ApiException(409, 'idempotency.in_progress', 'The first request with this Idempotency-Key has not finished; retry shortly.');
        }
        if (! hash_equals($stored->request_hash, $hash)) {
            throw new ApiException(409, 'idempotency.conflict', 'This Idempotency-Key was used with a different request.');
        }
        if ($stored->status === null) {
            throw new ApiException(409, 'idempotency.in_progress', 'The first request with this Idempotency-Key has not finished; retry shortly.');
        }

        $response = new HttpResponse($stored->response_body ?? '', $stored->status);
        if ($stored->response_content_type !== null) {
            $response->headers->set('Content-Type', $stored->response_content_type);
        }
        $response->headers->set('Idempotent-Replayed', 'true');

        return $response;
    }

    /** Method, path and body; an uploaded file counts by content so a different file is a different request. */
    private static function hash(Request $request): string
    {
        $files = array_map(
            static fn (mixed $file): string => $file instanceof UploadedFile ? (string) hash_file('sha256', $file->getRealPath()) : '',
            Arr::dot($request->allFiles()),
        );
        ksort($files);

        return hash('sha256', json_encode([$request->method(), $request->path(), $request->getContent(), $request->post(), $request->query(), $files], JSON_THROW_ON_ERROR));
    }
}
