<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Evidence\Provenance;
use Illuminate\Foundation\Http\FormRequest;

final class RegisterEvidenceRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return Provenance::rules();
    }

    public function provenance(): Provenance
    {
        return Provenance::fromRequest($this);
    }
}
