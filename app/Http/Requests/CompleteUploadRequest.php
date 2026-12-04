<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Evidence\CompletedPart;
use Illuminate\Foundation\Http\FormRequest;

final class CompleteUploadRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'parts' => ['required', 'array', 'min:1', 'max:10000'],
            'parts.*.number' => ['required', 'integer', 'min:1', 'max:10000'],
            'parts.*.etag' => ['required', 'string'],
        ];
    }

    /** @return list<CompletedPart> */
    public function completedParts(): array
    {
        $parts = [];
        foreach (array_keys($this->array('parts')) as $i) {
            $parts[] = new CompletedPart($this->integer("parts.{$i}.number"), $this->string("parts.{$i}.etag")->toString());
        }
        usort($parts, static fn (CompletedPart $a, CompletedPart $b): int => $a->number <=> $b->number);

        return $parts;
    }
}
