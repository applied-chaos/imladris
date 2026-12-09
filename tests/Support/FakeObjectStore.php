<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Evidence\ObjectStore;
use App\Evidence\OpenUpload;
use App\Evidence\UploadedPart;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

/** An in-memory object store with presigning, multipart and cross-bucket copy, bound over the real one by `install()`. */
final class FakeObjectStore implements ObjectStore
{
    /** @var array<string, array<string, string>> bucket => key => bytes */
    public array $buckets = ['imladris' => []];

    /** @var array<string, array<int, string>> upload id => part number => bytes */
    private array $uploads = [];

    /** @var array<string, OpenUpload> upload id => the upload, while open */
    private array $open = [];

    private int $nextUpload = 1;

    /** Keys written into the app bucket, in order, to prove nothing under originals is ever written twice. */
    /** @var list<string> */
    public array $writes = [];

    /** The next removal of a key under this prefix fails once, as when S3 drops out part way through a Purge. */
    public ?string $failNextWipeUnder = null;

    /** Keys removed with every version, in order. */
    /** @var list<string> */
    public array $wiped = [];

    public static function install(): self
    {
        $store = new self;
        app()->instance(ObjectStore::class, $store);

        return $store;
    }

    public function bucket(): string
    {
        return 'imladris';
    }

    public function initiateMultipart(string $key): string
    {
        $id = 'upload-'.$this->nextUpload++;
        $this->uploads[$id] = [];
        $this->open[$id] = new OpenUpload($key, $id, CarbonImmutable::now());

        return $id;
    }

    public function presignPart(string $key, string $uploadId, int $number, DateTimeInterface $expires): string
    {
        return "https://s3.test/imladris/{$key}?uploadId={$uploadId}&partNumber={$number}&expires={$expires->getTimestamp()}";
    }

    /** What a client does with a presigned URL. */
    public function putPart(string $uploadId, int $number, string $bytes): string
    {
        $this->uploads[$uploadId][$number] = $bytes;

        return '"'.md5($bytes).'"';
    }

    public function listParts(string $key, string $uploadId): ?array
    {
        if (! isset($this->uploads[$uploadId])) {
            return null;
        }
        $parts = [];
        foreach ($this->uploads[$uploadId] as $number => $bytes) {
            $parts[] = new UploadedPart($number, strlen($bytes), '"'.md5($bytes).'"');
        }

        return $parts;
    }

    public function completeMultipart(string $key, string $uploadId, array $parts): void
    {
        $bytes = '';
        foreach ($parts as $part) {
            $bytes .= $this->uploads[$uploadId][$part->number] ?? throw new RuntimeException("No part {$part->number}");
        }
        unset($this->uploads[$uploadId], $this->open[$uploadId]);
        $this->put($key, $bytes);
    }

    public function size(string $key, ?string $bucket = null): ?int
    {
        $bytes = $this->buckets[$bucket ?? 'imladris'][$key] ?? null;

        return $bytes === null ? null : strlen($bytes);
    }

    public function read(string $key): StreamInterface
    {
        return Utils::streamFor($this->buckets['imladris'][$key] ?? throw new RuntimeException("No object {$key}"));
    }

    public function readRange(string $key, int $first, int $last): StreamInterface
    {
        return Utils::streamFor(substr($this->buckets['imladris'][$key] ?? throw new RuntimeException("No object {$key}"), $first, $last - $first + 1));
    }

    public function copyFrom(string $bucket, string $sourceKey, string $key): void
    {
        $this->put($key, $this->buckets[$bucket][$sourceKey] ?? throw new RuntimeException("No object {$bucket}/{$sourceKey}"));
    }

    public function delete(string $key): void
    {
        unset($this->buckets['imladris'][$key]);
    }

    public function deleteAllVersions(string $key): void
    {
        if ($this->failNextWipeUnder !== null && str_starts_with($key, $this->failNextWipeUnder)) {
            $this->failNextWipeUnder = null;
            throw new RuntimeException('S3 went away');
        }
        unset($this->buckets['imladris'][$key]);
        $this->wiped[] = $key;
    }

    public function abortMultipart(string $key, string $uploadId): void
    {
        unset($this->uploads[$uploadId], $this->open[$uploadId]);
    }

    public function listOpenUploads(string $prefix): array
    {
        return array_values(array_filter($this->open, static fn (OpenUpload $upload): bool => str_starts_with($upload->key, $prefix)));
    }

    /** @return list<string> */
    public function openUploadIds(): array
    {
        return array_keys($this->open);
    }

    public function put(string $key, string $bytes, string $bucket = 'imladris'): void
    {
        $this->buckets[$bucket][$key] = $bytes;
        $bucket === 'imladris' && $this->writes[] = $key;
    }

    public function has(string $key): bool
    {
        return isset($this->buckets['imladris'][$key]);
    }
}
