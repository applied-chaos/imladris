<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Records\Tlp;
use App\Reports\Selection\EventsLayout;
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
            'finding_order' => ['sometimes', 'array', 'max:2000'],
            'finding_order.*' => ['string', 'max:20', 'distinct'],
            'layout' => ['sometimes', Rule::enum(EventsLayout::class)],
        ];
    }

    public function selection(): ?ReportSelection
    {
        if (! $this->has('exclude') && ! $this->has('events') && ! $this->has('finding_order') && ! $this->has('layout')) {
            return null;
        }
        $exclude = $this->has('exclude') ? array_values(array_filter($this->array('exclude'), is_string(...))) : null;

        $order = $this->has('finding_order') ? array_values(array_filter($this->array('finding_order'), is_string(...))) : null;

        return new ReportSelection($exclude, $this->enum('events', EventsMode::class), findingOrder: $order, layout: $this->enum('layout', EventsLayout::class));
    }
}
