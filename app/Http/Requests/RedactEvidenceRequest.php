<?php

declare(strict_types=1);

namespace App\Http\Requests;

final class RedactEvidenceRequest extends EvidenceMetaRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            ...$this->metaRules(),
            'file' => ['required', 'file'],
        ];
    }
}
