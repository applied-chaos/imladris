<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Timeline\Track;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateAgentRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['default_track' => ['present', 'nullable', Rule::enum(Track::class)]];
    }

    public function defaultTrack(): ?Track
    {
        return Track::tryFrom($this->string('default_track')->toString());
    }
}
