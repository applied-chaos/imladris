<?php

declare(strict_types=1);

namespace App\Http\Api;

use RuntimeException;

/** Throw to answer an API request with a structured error; `ApiErrors` renders it, so no controller builds an error body. */
final class ApiException extends RuntimeException
{
    /** @param array<string, list<string>>|null $errors */
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly ?array $errors = null,
    ) {
        parent::__construct($message);
    }
}
