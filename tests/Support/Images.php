<?php

declare(strict_types=1);

namespace Tests\Support;

/** Small generated images for avatar tests. */
final class Images
{
    /**
     * @param  int<1, max>  $width
     * @param  int<1, max>  $height
     */
    public static function png(int $width = 64, int $height = 64): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, $width, $height, (int) imagecolorallocate($image, 200, 40, 40));
        imagefilledrectangle($image, 0, 0, intdiv($width, 2), intdiv($height, 2), (int) imagecolorallocate($image, 20, 90, 200));
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    /** A JPEG carrying an EXIF segment with a marker string, to prove it does not survive. */
    public static function jpegWithExif(string $marker = 'SECRET-GPS-POSITION'): string
    {
        $image = imagecreatetruecolor(300, 200);
        ob_start();
        imagejpeg($image);
        $jpeg = (string) ob_get_clean();
        $payload = "Exif\0\0".$marker;

        return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($payload) + 2).$payload.substr($jpeg, 2);
    }

    public static function svg(): string
    {
        return '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10"/></svg>';
    }
}
