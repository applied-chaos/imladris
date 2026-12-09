<?php

declare(strict_types=1);

namespace App\Evidence;

/** An object already in S3, named `s3://bucket/key`. */
final readonly class ImportSource
{
    private function __construct(public string $bucket, public string $key) {}

    public static function parse(string $uri): ?self
    {
        if (preg_match('#^s3://([a-z0-9][a-z0-9.\-]{1,61}[a-z0-9])/(.+)$#', $uri, $match) !== 1) {
            return null;
        }

        return new self($match[1], $match[2]);
    }

    public function uri(): string
    {
        return "s3://{$this->bucket}/{$this->key}";
    }
}
