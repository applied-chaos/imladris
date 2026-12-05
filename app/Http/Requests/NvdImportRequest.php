<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class NvdImportRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['cves' => ['required', 'array', 'min:1', 'max:100'], 'cves.*' => ['required', 'string', 'max:32']];
    }

    /** @return list<string> */
    public function cves(): array
    {
        $out = [];
        foreach ((array) $this->input('cves') as $cve) {
            $out[] = is_string($cve) ? $cve : '';
        }

        return $out;
    }
}
