<?php

declare(strict_types=1);

namespace App\Nvd;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** NVD's CVE API 2.0, one CVE per request. */
final class NvdClient
{
    /**
     * @return NvdCve|null null when NVD does not know the CVE
     *
     * @throws NvdUnreachable
     */
    public function fetch(string $cveId): ?NvdCve
    {
        $url = config('nvd.api_url');
        $key = config('nvd.api_key');
        $request = Http::timeout(20)->acceptJson();
        if (is_string($key) && $key !== '') {
            $request = $request->withHeaders(['apiKey' => $key]);
        }
        try {
            $response = $request->get(is_string($url) ? $url : '', ['cveId' => $cveId]);
        } catch (ConnectionException $e) {
            throw new NvdUnreachable($e->getMessage(), $e);
        }
        if ($response->status() === 404) {
            return null;
        }
        if ($response->failed()) {
            throw new NvdUnreachable("HTTP {$response->status()}");
        }
        $body = $response->json();
        $entries = is_array($body) && is_array($body['vulnerabilities'] ?? null) ? $body['vulnerabilities'] : [];
        foreach ($entries as $entry) {
            if (is_array($entry) && is_array($entry['cve'] ?? null) && ($cve = NvdCve::parse($entry['cve'])) !== null && $cve->cveId === $cveId) {
                return $cve;
            }
        }

        return null;
    }
}
