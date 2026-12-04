<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Theme;

/**
 * The three pixel operations both brand uploads need: contain, colour, encode.
 *
 * Extracted so the logo and the favicon cannot drift apart. The square rule is the one
 * an admin notices - "contained, never stretched, never upscaled" - and a second copy
 * of it in a second class is how one of them grows a bug the other does not have.
 *
 * No exception of its own: each caller has its own refusal (InvalidLogo, InvalidFavicon)
 * with its own limit and its own sentence, so these return null and the caller decides
 * what to tell the person who uploaded the file.
 */
final class Raster
{
    /**
     * One square: the brand colour behind, the image contained and centred.
     *
     * `contain` is the whole point - the scale is the smaller of the two fits, so the
     * image is never stretched to fill the square and never cropped to fake one. An
     * image narrower than it is tall gets brand-coloured bars either side, and an image
     * smaller than the square sits at its own size instead of being blown up.
     */
    public static function contain(\GdImage $source, int $size, int $background): ?\GdImage
    {
        // A square of at least one pixel: a zero-sized canvas is not an icon, and GD
        // answers false rather than an image.
        $side = max(1, $size);

        $canvas = imagecreatetruecolor($side, $side);

        if ($canvas === false) {
            return null;
        }

        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, $background);

        $width = imagesx($source);
        $height = imagesy($source);

        // Never bigger than the source: the same "no upscale" rule the wide logo
        // renditions follow, applied to the axis that has room.
        $scale = min($side / max(1, $width), $side / max(1, $height), 1.0);
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));

        imagealphablending($canvas, true);
        imagecopyresampled(
            $canvas,
            $source,
            (int) round(($side - $targetWidth) / 2),
            (int) round(($side - $targetHeight) / 2),
            0,
            0,
            $targetWidth,
            $targetHeight,
            $width,
            $height,
        );

        return $canvas;
    }

    /**
     * A #rrggbb brand colour as a GD colour, defaulting to the shipped primary so an
     * instance with no saved row still gets an icon that matches its own skin.
     */
    public static function colour(?string $colour): int
    {
        $value = is_string($colour) && preg_match('/^#[0-9a-f]{6}$/', strtolower($colour)) === 1
            ? strtolower($colour)
            : strtolower((string) config('theme.primary'));

        // A GD colour is a packed integer, not an allocation: the same value works on
        // every image, which is why no temporary canvas is needed to make one.
        return ((int) hexdec(substr($value, 1, 2)) << 16)
            | ((int) hexdec(substr($value, 3, 2)) << 8)
            | (int) hexdec(substr($value, 5, 2));
    }

    /**
     * The bytes of one rendition, re-encoded from the decoded pixels.
     *
     * Re-encoding is what strips EXIF (the camera, the GPS position and the owner's name
     * never reach the public disk) and what refuses a file whose header lies about its
     * type. Null means "this extension cannot be encoded", and the caller refuses it.
     */
    public static function encode(\GdImage $image, string $extension): ?string
    {
        ob_start();

        $encoded = match ($extension) {
            'png' => imagepng($image),
            'jpg' => imagejpeg($image, null, 90),
            'webp' => imagewebp($image, null, 90),
            default => false,
        };

        $bytes = (string) ob_get_clean();

        return $encoded === false ? null : $bytes;
    }
}
