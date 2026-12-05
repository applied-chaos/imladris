<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class UploadAvatarRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        // The size limit is in kilobytes; content is judged by AvatarImage, never by the claimed type.
        return ['image' => ['required', 'file', 'max:5120']];
    }
}
