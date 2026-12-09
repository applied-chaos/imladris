<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class AuditExportRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['descendants' => ['sometimes', 'in:true,false']];
    }

    /** Whether sub-incidents are included (the default). */
    public function descendants(): bool
    {
        return $this->query('descendants') !== 'false';
    }
}
