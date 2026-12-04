<?php

declare(strict_types=1);

namespace App\Http;

use Illuminate\Http\Response;

/** The attachment every export download answers with, carrying the file's SHA-256 for the client to check. */
final class ExportDownload
{
    public static function file(string $content, string $mediaType, string $filename, ?string $sha256): Response
    {
        return response($content, 200, [
            'Content-Type' => $mediaType,
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'X-Export-SHA256' => (string) $sha256,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
