<?php

declare(strict_types=1);

namespace App\Http\Requests;

final class BeginUploadRequest extends EvidenceMetaRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            ...$this->metaRules(),
            'size_bytes' => ['required', 'integer', 'min:1'],
            'sha256' => ['required', 'string', 'regex:/^[0-9a-fA-F]{64}$/'],
            'filename' => ['nullable', 'string', 'max:255'],
        ];
    }
}
