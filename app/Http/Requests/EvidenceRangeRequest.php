<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Evidence\Reference;
use App\Http\Api\ApiException;
use Illuminate\Foundation\Http\FormRequest;

/** The one range (`?bytes=` or `?lines=`) asked of an Evidence Item's content. */
final class EvidenceRangeRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['bytes' => ['sometimes', 'string', 'regex:/^\d+-\d+$/'], 'lines' => ['sometimes', 'string', 'regex:/^\d+-\d+$/']];
    }

    public function reference(): Reference
    {
        $kind = match (true) {
            $this->has('bytes') && ! $this->has('lines') => 'bytes',
            $this->has('lines') && ! $this->has('bytes') => 'lines',
            default => null,
        };
        $reference = $kind === null ? null : Reference::parse($kind.':'.$this->string($kind)->toString());

        return $reference ?? throw new ApiException(422, 'evidence.range_invalid', 'Give exactly one range: ?bytes=first-last (zero-based) or ?lines=first-last (from 1), first no greater than last.', ['range' => ['Give exactly one of bytes or lines, as first-last.']]);
    }
}
