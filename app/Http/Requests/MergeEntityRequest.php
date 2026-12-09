<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Entities\Entity;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/** Merge the route's Entity into another: which one (`into`, a reference or id), the Revision read as `based_on`, and why. */
final class MergeEntityRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'into' => ['required', 'string', 'max:64'],
            'based_on' => ['required', 'uuid'],
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isEmpty() && $this->target() === null) {
                $validator->errors()->add('into', 'No such Entity.');
            }
        });
    }

    public function into(): Entity
    {
        return $this->target() ?? throw new \LogicException('Validated: the target exists.');
    }

    public function basedOn(): string
    {
        return $this->string('based_on')->toString();
    }

    public function reason(): string
    {
        return trim($this->string('reason')->toString());
    }

    private function target(): ?Entity
    {
        return Entity::findByIdOrReference($this->string('into')->toString());
    }
}
