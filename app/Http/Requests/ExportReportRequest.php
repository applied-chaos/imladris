<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Reports\ReportFormat;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ExportReportRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['format' => ['required', Rule::enum(ReportFormat::class)]];
    }

    public function exportFormat(): ReportFormat
    {
        return ReportFormat::from($this->string('format')->toString());
    }
}
