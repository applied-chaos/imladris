<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Http\Api\ApiException;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Date;

/** The `as_of` of a report (query string to read one, body to publish one); omitted means now. */
final class ReportRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['as_of' => ['sometimes', 'nullable', 'date']];
    }

    /** The instant the report is as of: given (never in the future, so a report never claims to know what is not yet recorded) or now. */
    public function asOf(): CarbonImmutable
    {
        $now = CarbonImmutable::instance(Date::now());
        if (! $this->filled('as_of')) {
            return $now;
        }
        $given = CarbonImmutable::parse($this->string('as_of')->toString(), 'UTC');
        if ($given > $now) {
            throw new ApiException(422, 'validation.failed', 'The report is invalid: see errors.', ['/as_of' => ['A report cannot be as of a time that has not happened yet.']]);
        }

        return $given;
    }
}
