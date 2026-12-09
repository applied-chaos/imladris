<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Api\ApiException;
use App\Http\Api\SchemaVersion;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Alias `schema`: a write (anything but GET, HEAD, OPTIONS) must send a supported `schema_version` in its body (a DELETE may use the query). */
final class RequireSchemaVersion
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe()) {
            return $next($request);
        }

        $version = $request->input('schema_version');
        if ($version === null || $version === '') {
            throw new ApiException(422, 'schema_version.required', 'Send schema_version with every write.', ['schema_version' => ['The schema_version field is required.']]);
        }
        if (! is_numeric($version) || ! in_array((int) $version, SchemaVersion::SUPPORTED, true)) {
            $supported = implode(', ', SchemaVersion::SUPPORTED);
            throw new ApiException(422, 'schema_version.unsupported', "schema_version is not supported; use one of: {$supported}.", ['schema_version' => ["Supported: {$supported}."]]);
        }

        return $next($request);
    }
}
