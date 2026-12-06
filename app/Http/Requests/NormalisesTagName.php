<?php

declare(strict_types=1);

namespace App\Http\Requests;

trait NormalisesTagName
{
    protected function prepareForValidation(): void
    {
        $name = $this->input('name');
        if (is_string($name)) {
            $this->merge(['name' => strtolower(trim($name))]);
        }
    }
}
