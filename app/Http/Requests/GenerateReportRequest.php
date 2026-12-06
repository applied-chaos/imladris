<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Records\Tlp;
use App\Reports\Selection\EventsMode;
use App\Reports\Selection\ReportSelection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class GenerateReportRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'ceiling' => ['sometimes', Rule::enum(Tlp::class)],
            'exclude' => ['sometimes', 'array', 'max:2000'],
            'exclude.*' => ['string', 'max:20'],
            'events' => ['sometimes', Rule::enum(EventsMode::class)],
        ];
    }

    /** Null when neither `exclude` nor `events` was sent (the defaults apply). */
    public function selection(): ?ReportSelection
    {
        if (! $this->has('exclude') && ! $this->has('events')) {
            return null;
        }
        $exclude = $this->has('exclude') ? array_values(array_filter($this->array('exclude'), is_string(...))) : null;

        return new ReportSelection($exclude, $this->enum('events', EventsMode::class));
    }
}
