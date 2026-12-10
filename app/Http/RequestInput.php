<?php

declare(strict_types=1);

namespace App\Http;

use App\Http\Api\ApiException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use JsonException;

/** Request parsing shared by controllers and form requests. */
final class RequestInput
{
    /** The instant typed under `$key` (read as UTC when it carries no offset), or null when absent. */
    public static function instant(Request $request, string $key): ?CarbonImmutable
    {
        return $request->filled($key) ? CarbonImmutable::parse($request->string($key)->toString(), 'UTC') : null;
    }

    /** The `as_of` instant, or null for "now". */
    public static function asOf(Request $request): ?CarbonImmutable
    {
        return self::instant($request, 'as_of');
    }

    /** The body decoded with objects, so an empty `{}` is not mistaken for a list. */
    public static function jsonBody(Request $request): mixed
    {
        try {
            return json_decode($request->getContent(), false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new ApiException(422, 'validation.failed', 'The body is not valid JSON.');
        }
    }
}
