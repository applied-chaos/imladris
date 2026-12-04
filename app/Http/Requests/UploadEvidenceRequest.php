<?php

declare(strict_types=1);

namespace App\Http\Requests;

final class UploadEvidenceRequest extends EvidenceMetaRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            ...$this->metaRules(),
            'file' => ['required', 'file'],
            'sha256' => ['nullable', 'string', 'regex:/^[0-9a-fA-F]{64}$/'],
        ];
    }
}
