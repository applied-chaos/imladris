<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Http\Api\ApiException;
use App\Purges\PurgeSubject;
use App\References\Reference;
use Illuminate\Foundation\Http\FormRequest;

final class PurgeRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'subject' => ['required', 'string', 'max:40'],
            'reason' => ['required', 'string', 'max:2000'],
            'confirm' => ['required', 'string', 'max:40'],
        ];
    }

    /** The display reference of what to purge: an Incident, Evidence Item or Observation. */
    public function subject(): string
    {
        $reference = Reference::parse($this->string('subject')->toString());
        if ($reference === null || PurgeSubject::forReference($reference->type) === null) {
            throw new ApiException(422, 'validation.failed', 'Name an Incident, Evidence Item or Observation by its reference, such as EVD-90.', ['subject' => ['Name an Incident, Evidence Item or Observation by its reference, such as EVD-90.']]);
        }

        return (string) $reference;
    }

    public function reason(): string
    {
        return trim($this->string('reason')->toString());
    }

    /** Typing the reference again is the confirmation. */
    public function confirmed(): bool
    {
        return strcasecmp(trim($this->string('confirm')->toString()), $this->subject()) === 0;
    }
}
