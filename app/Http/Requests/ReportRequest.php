<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Date;

/** The `as_of` of a report (query string to read one, body to publish one); omitted means now. */
final class ReportRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['as_of' => ['sometimes', 'nullable', 'date', 'before_or_equal:now']];
    }

    /** The instant the report is as of: the one given (the rules keep it from being in the future, so a report never claims to know what is not yet recorded) or now. */
    public function asOf(): CarbonImmutable
    {
        return $this->filled('as_of') ? CarbonImmutable::parse($this->string('as_of')->toString(), 'UTC') : CarbonImmutable::instance(Date::now());
    }
}
