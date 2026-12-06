<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ConfirmImportRequest extends FormRequest
{
    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return ['confirm' => ['required', 'string', 'in:'.$this->code()], 'with_dependents' => ['sometimes', 'boolean']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['confirm.in' => "Type {$this->code()} to confirm"];
    }

    private function code(): string
    {
        $import = $this->route('import');

        return is_string($import) ? $import : '';
    }
}
