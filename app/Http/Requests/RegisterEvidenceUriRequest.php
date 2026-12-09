<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Evidence\ImportSource;
use App\Evidence\Provenance;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

final class RegisterEvidenceUriRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [...Provenance::rules(), 'uri' => ['required', 'string', 'max:2000']];
    }

    public function provenance(): Provenance
    {
        return Provenance::fromRequest($this);
    }

    public function source(): ImportSource
    {
        return ImportSource::parse($this->string('uri')->toString()) ?? throw ValidationException::withMessages(['uri' => 'Use s3://bucket/key.']);
    }
}
