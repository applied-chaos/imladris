<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Records\Tlp;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class GenerateReportRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['ceiling' => ['sometimes', Rule::enum(Tlp::class)]];
    }
}
