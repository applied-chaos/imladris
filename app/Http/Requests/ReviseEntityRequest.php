<?php

declare(strict_types=1);

namespace App\Http\Requests;

/** A new Revision of an Entity: the whole new content, the Revision it was based on, and why. */
final class ReviseEntityRequest extends EntityPayloadRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [...parent::rules(), 'based_on' => ['required', 'uuid']];
    }

    protected function reasonRules(): array
    {
        return ['required', 'string', 'max:1000'];
    }

    public function basedOn(): string
    {
        return $this->string('based_on')->toString();
    }
}
