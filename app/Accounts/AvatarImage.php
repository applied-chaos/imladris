<?php

declare(strict_types=1);

namespace App\Accounts;

use GdImage;

/**
 * Turns any raster image GD can read into a 256x256 square WebP. Re-encoding drops every byte of
 * metadata, and anything GD cannot read as a raster (SVG included) is refused, so input is never trusted.
 */
final class AvatarImage
{
    public const int SIZE = 256;

    private const int MAX_PIXELS = 25_000_000;

    private const array TYPES = [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF, IMAGETYPE_WEBP];

    /** @throws InvalidAvatar */
    public static function normalise(string $bytes): string
    {
        $info = $bytes === '' ? false : @getimagesizefromstring($bytes);
        if ($info === false || ! in_array($info[2], self::TYPES, true)) {
            throw new InvalidAvatar('That file is not a PNG, JPEG, GIF or WebP image.');
        }
        [$width, $height] = $info;
        if ($width < 1 || $height < 1 || $width * $height > self::MAX_PIXELS) {
            throw new InvalidAvatar('That image is too large to process.');
        }

        $source = @imagecreatefromstring($bytes);
        if ($source === false) {
            throw new InvalidAvatar('That image could not be read.');
        }
        if ($info[2] === IMAGETYPE_JPEG) {
            $source = self::upright($source, $bytes);
        }

        return self::encode($source);
    }

    private static function upright(GdImage $image, string $bytes): GdImage
    {
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            return $image;
        }
        fwrite($stream, $bytes);
        rewind($stream);
        $exif = @exif_read_data($stream);
        fclose($stream);

        $angle = match (is_array($exif) ? ($exif['Orientation'] ?? 1) : 1) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        return $angle === 0 ? $image : (imagerotate($image, $angle, 0) ?: $image);
    }

    private static function encode(GdImage $source): string
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $side = min($width, $height);

        $square = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagealphablending($square, false);
        imagesavealpha($square, true);
        imagefill($square, 0, 0, (int) imagecolorallocatealpha($square, 0, 0, 0, 127));
        imagecopyresampled($square, $source, 0, 0, intdiv($width - $side, 2), intdiv($height - $side, 2), self::SIZE, self::SIZE, $side, $side);

        ob_start();
        imagewebp($square, null, 85);
        $webp = (string) ob_get_clean();

        return $webp !== '' ? $webp : throw new InvalidAvatar('That image could not be converted.');
    }
}
