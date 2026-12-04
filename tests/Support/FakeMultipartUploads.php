<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Evidence\MultipartUpload;
use App\Evidence\MultipartUploads;
use App\Evidence\UploadPart;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** An in-memory S3 multipart upload: tests "PUT" parts, `complete` assembles them on the faked Evidence disk. */
final class FakeMultipartUploads implements MultipartUploads
{
    /** @var array<string, array<int, string>> */
    private array $parts = [];

    /** @var array<string, string> */
    private array $keys = [];

    public int $completions = 0;

    public static function install(): self
    {
        $fake = new self;
        app()->instance(MultipartUploads::class, $fake);

        return $fake;
    }

    public function begin(string $key, int $size, int $partBytes): MultipartUpload
    {
        $id = 'upload-'.(count($this->keys) + 1);
        $this->keys[$id] = $key;
        $parts = [];
        for ($n = 1; $n <= (int) ceil($size / $partBytes); $n++) {
            $parts[] = new UploadPart($n, "https://s3.test/{$key}?uploadId={$id}&partNumber={$n}");
        }

        return new MultipartUpload($id, $partBytes, $parts);
    }

    /** What the client does with a presigned URL; returns the part's ETag. */
    public function put(string $uploadId, int $number, string $bytes): string
    {
        $this->parts[$uploadId][$number] = $bytes;

        return md5($bytes);
    }

    public function complete(string $key, string $uploadId, array $parts): void
    {
        $this->completions++;
        if (! isset($this->keys[$uploadId])) {
            throw new RuntimeException('Unknown upload');
        }
        $body = '';
        foreach ($parts as $part) {
            $body .= $this->parts[$uploadId][$part->number] ?? throw new RuntimeException("Part {$part->number} was never uploaded");
        }
        Storage::disk('evidence')->put($key, $body);
    }
}
