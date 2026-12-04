<?php

declare(strict_types=1);

namespace App\Evidence;

use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToReadFile;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Read access to the bytes of one item on the Evidence disk. */
final class StoredContent
{
    /**
     * @return resource
     *
     * @throws NotFoundHttpException when the object is not on the disk
     */
    public static function stream(Evidence $evidence)
    {
        try {
            $stream = Storage::disk(StoreEvidence::disk())->readStream($evidence->storage_key);
        } catch (UnableToReadFile) {
            $stream = null;
        }

        return is_resource($stream) ? $stream : throw new NotFoundHttpException('The stored content is missing');
    }

    /** SHA-256 of the stored bytes. */
    public static function hash(Evidence $evidence): string
    {
        $stream = self::stream($evidence);
        try {
            $context = hash_init('sha256');
            hash_update_stream($context, $stream);

            return hash_final($context);
        } finally {
            fclose($stream);
        }
    }
}
