<?php

declare(strict_types=1);

namespace FlipbookKit\Processing;

use GdImage;
use RuntimeException;

/**
 * Link previews want a landscape JPEG of about 1200 x 630, and would crop an
 * upright cover to a strip. This puts the whole cover on a blurred, darkened
 * copy of itself.
 */
final class ShareImage
{
    public const WIDTH = 1200;

    public const HEIGHT = 630;

    private const MARGIN = 36;

    public static function available(): bool
    {
        return function_exists('imagecreatefromjpeg');
    }

    public static function make(string $cover, string $target): void
    {
        $image = @imagecreatefromjpeg($cover);
        if ($image === false) {
            throw new RuntimeException('The cover is not a readable JPEG.');
        }
        [$width, $height] = [imagesx($image), imagesy($image)];

        // The middle of the cover, in the shape of the result. Blurring a tiny
        // copy and then the enlargement leaves no lettering visible.
        $scale = min($width / self::WIDTH, $height / self::HEIGHT);
        [$w, $h] = [max(1, (int) ($scale * self::WIDTH)), max(1, (int) ($scale * self::HEIGHT))];
        $small = self::canvas(60, 32);
        imagecopyresampled($small, $image, 0, 0, intdiv($width - $w, 2), intdiv($height - $h, 2), 60, 32, $w, $h);
        self::blur($small, 6);
        // Not imagecopyresampled, which would show the 60 x 32 pixels as blocks.
        $result = imagescale($small, self::WIDTH, self::HEIGHT, IMG_BICUBIC) ?: throw new RuntimeException('GD cannot enlarge an image.');
        self::blur($result, 10);
        imagefilter($result, IMG_FILTER_BRIGHTNESS, -80);

        $scale = min(1, (self::WIDTH - 2 * self::MARGIN) / $width, (self::HEIGHT - 2 * self::MARGIN) / $height);
        [$w, $h] = [max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale))];
        imagecopyresampled($result, $image, intdiv(self::WIDTH - $w, 2), intdiv(self::HEIGHT - $h, 2), 0, 0, $w, $h, $width, $height);

        if (! imagejpeg($result, $target, 85)) {
            throw new RuntimeException('The share image cannot be written.');
        }
    }

    private static function canvas(int $width, int $height): GdImage
    {
        return imagecreatetruecolor($width, $height) ?: throw new RuntimeException('GD cannot make an image.');
    }

    private static function blur(GdImage $image, int $times): void
    {
        for ($i = 0; $i < $times; $i++) {
            imagefilter($image, IMG_FILTER_GAUSSIAN_BLUR);
        }
    }
}
