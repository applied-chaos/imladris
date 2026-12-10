<?php

declare(strict_types=1);

namespace App\Http\Api;

use App\Assertions\AssertionRefused;
use App\Data\ErrorData;
use App\Entities\MergeRefusal;
use App\Entities\MergeRefused;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** The one place an exception on `/api/*` becomes the `ErrorData` body. Returns null for anything that is not an API request. */
final class ApiErrors
{
    public function __invoke(Throwable $e, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*')) {
            return null;
        }

        return match (true) {
            $e instanceof ApiException => self::response($e->status, $e->errorCode, $e->getMessage(), $e->errors),
            $e instanceof MergeRefused && $e->refusal === MergeRefusal::Itself => self::response(422, 'validation.failed', $e->getMessage(), ['into' => [$e->getMessage()]]),
            $e instanceof MergeRefused => self::response(409, $e->refusal->value, $e->getMessage()),
            $e instanceof AssertionRefused => self::response($e->refusal->status(), $e->refusal->value, $e->getMessage(), $e->errors),
            $e instanceof ValidationException => self::response(422, 'validation.failed', $e->getMessage(), self::fields($e)),
            $e instanceof AuthenticationException => self::response(401, 'auth.unauthenticated', 'Not signed in.'),
            $e instanceof AuthorizationException => self::response(403, 'auth.forbidden', $e->getMessage() ?: 'This action is not allowed.'),
            $e instanceof HttpExceptionInterface => self::response($e->getStatusCode(), self::codeFor($e->getStatusCode()), $e->getMessage() ?: self::codeFor($e->getStatusCode()), headers: $e->getHeaders()),
            default => null,
        };
    }

    /**
     * @param  array<string, list<string>>|null  $errors
     * @param  array<mixed>  $headers
     */
    public static function response(int $status, string $code, string $message, ?array $errors = null, array $headers = []): JsonResponse
    {
        $body = new ErrorData($message, $code, $errors);

        return response()->json(array_filter($body->toArray(), static fn (mixed $v): bool => $v !== null), $status, $headers);
    }

    public static function codeFor(int $status): string
    {
        return match ($status) {
            401 => 'auth.unauthenticated',
            403 => 'auth.forbidden',
            404 => 'not_found',
            405 => 'method_not_allowed',
            409 => 'conflict',
            419 => 'csrf.mismatch',
            422 => 'validation.failed',
            429 => 'rate_limited',
            default => $status >= 500 ? 'server.error' : "http.{$status}",
        };
    }

    /** @return array<string, list<string>> */
    private static function fields(ValidationException $e): array
    {
        $fields = [];
        foreach ($e->validator->errors()->messages() as $field => $messages) {
            $fields[$field] = array_values($messages);
        }

        return $fields;
    }
}
