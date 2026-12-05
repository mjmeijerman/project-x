<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Theme;

use Illuminate\Contracts\Filesystem\Factory as FilesystemManager;

/**
 * Turns the favicon upload into the files a browser actually asks for.
 *
 * A favicon is not a wordmark: it is a square seen at 32 pixels, so it is stored as a
 * square and never cropped. An upload that is not square is **contained** on the brand
 * colour - the whole image, centred, at its own ratio - because cropping a mark to a
 * square is a decision the admin should make in their own editor, not one a controller
 * makes for them.
 *
 * Three sizes, in the same directory the logo lives in:
 *
 *   favicon-32.png    the tab
 *   favicon-96.png    a bookmark/shortcut tile at 2x
 *   favicon-180.png   the phone's home screen (apple-touch-icon)
 *
 * Why no `favicon.ico`: an .ico is a second container format with its own encoder, and
 * nothing in the project's dependencies writes one. Every browser that mattered for
 * `<link rel="icon">` for the last decade reads PNG, and the shipped `public/favicon.ico`
 * stays as the fallback for the one case a link set cannot cover: no icon at all.
 *
 * An SVG is stored byte for byte and served as `image/svg+xml`, because rasterising one
 * needs a renderer (librsvg or Imagick) that this image does not ship and the spec
 * forbids adding. It is only served after a static check that it carries no script and
 * no external reference: the brand route serves it from the instance's own origin, where
 * a document with script in it would be an XSS hole (ADR-0006).
 *
 * What arrives is a phone photograph as often as it is a mark, so the ceiling is an
 * *input* ceiling - Raster::MAX_UPLOAD_BYTES, 12 MB - and never a demand that the admin
 * shrink anything: a 4032 x 3024, 5 MB JPEG is decoded, contained, re-encoded as PNG and
 * stored as 32, 96 and 180 pixels. A browser that hands over a 4000 x 4000 crop gets
 * exactly the same 180 x 180 file, because the size that is stored is decided here.
 */
final readonly class FaviconRenditions
{
    /** The sizes a browser asks for, smallest first. */
    public const SIZES = [32, 96, 180];

    /** The size a page links as its one and only tab icon. */
    public const TAB_SIZE = 32;

    /** The per-instance directory on the public disk: the same one the logo uses. */
    public const DIRECTORY = 'brand/';

    /** The file name of an SVG favicon, which is served as it was uploaded. */
    public const SVG_NAME = 'favicon.svg';

    public function __construct(private FilesystemManager $filesystems) {}

    /**
     * Stores the renditions of an uploaded favicon and returns the path the appearance
     * row keeps: the 180px rendition (the largest it writes), or the SVG itself.
     *
     * @throws InvalidFavicon
     */
    public function store(string $upload, string $instance, ?string $background = null): string
    {
        // The panel stages the upload on the private disk; only the renditions reach the
        // public disk, which is what keeps a 12 MB phone photo with its EXIF off the web.
        $sourcePath = $this->filesystems->disk('local')->path($upload);
        $bytes = (int) @filesize($sourcePath);

        // Which ceiling applies depends on what the file *is*, not on what it is named:
        // an SVG is a document with a megabyte, a photograph gets twelve. Both are input
        // limits - what is stored is the rendition, never this file.
        $svg = $this->isSvg($sourcePath);
        $ceiling = $svg ? Raster::MAX_SVG_BYTES : Raster::MAX_UPLOAD_BYTES;

        if ($bytes > $ceiling) {
            throw $svg ? InvalidFavicon::svgTooLarge($bytes) : InvalidFavicon::tooLarge($bytes);
        }

        $directory = self::DIRECTORY.$this->slug($instance);
        $disk = $this->filesystems->disk('public');

        if ($svg) {
            $contents = (string) @file_get_contents($sourcePath);

            if (! $this->svgIsSelfContained($contents)) {
                throw InvalidFavicon::unsafeSvg();
            }

            $path = $directory.'/'.self::SVG_NAME;

            $disk->put($path, $contents);

            // The raster set of an earlier upload would otherwise stay behind and be
            // linked beside the SVG: two favicons for one instance.
            $this->forgetRasters($directory);
            $this->filesystems->disk('local')->delete($upload);

            return $path;
        }

        $image = $this->decode($sourcePath);
        $brand = Raster::colour($background);
        $largest = '';

        foreach (self::SIZES as $size) {
            $square = Raster::contain($image, $size, $brand);

            if ($square === null) {
                throw InvalidFavicon::unreadable();
            }

            $encoded = Raster::encode($square, 'png');

            if ($encoded === null) {
                throw InvalidFavicon::unreadable();
            }

            $path = sprintf('%s/favicon-%d.png', $directory, $size);

            $disk->put($path, $encoded);

            $largest = $path;
        }

        // The same rule in the other direction: an SVG from an earlier upload is gone
        // once a raster icon is saved, so the page never holds two answers.
        $disk->delete($directory.'/'.self::SVG_NAME);
        $this->filesystems->disk('local')->delete($upload);

        return $largest;
    }

    /**
     * Removes the favicon this instance uploaded, and nothing else.
     *
     * The logo's `icon-*` renditions stay: they are the fallback a removed favicon falls
     * back to, and deleting them here would blank the tab instead of showing the logo.
     */
    public function forget(string $instance): void
    {
        $directory = self::DIRECTORY.$this->slug($instance);

        $this->forgetRasters($directory);
        $this->filesystems->disk('public')->delete($directory.'/'.self::SVG_NAME);
    }

    /**
     * Whether an upload is a square image, which is the one shape a tab icon has.
     *
     * Not a refusal: a non-square upload is contained, and the page says so before it is
     * saved. This is what the help text and the previews are about, and what a test can
     * assert without decoding pixels.
     */
    public function isSquare(string $upload): bool
    {
        $size = @getimagesize($this->filesystems->disk('local')->path($upload));

        return is_array($size) && $size[0] === $size[1];
    }

    private function forgetRasters(string $directory): void
    {
        foreach (self::SIZES as $size) {
            $this->filesystems->disk('public')->delete(sprintf('%s/favicon-%d.png', $directory, $size));
        }
    }

    private function isSvg(string $sourcePath): bool
    {
        // The extension is a hint from the browser, not a fact about the bytes: what
        // decides is the document's own root element.
        $start = (string) @file_get_contents($sourcePath, false, null, 0, 512);

        return preg_match('/<svg\b/i', $start) === 1;
    }

    /**
     * A static SVG with no script and nothing to fetch.
     *
     * The brand route serves this file from the instance's own origin, so "an SVG is a
     * document" is the whole risk: a `<script>`, an `on…` handler, a `<foreignObject>`
     * (which may carry HTML) or a reference to another origin would all be code that
     * runs as this deployment. Fonts and inline `style` are fine.
     */
    private function svgIsSelfContained(string $contents): bool
    {
        if (preg_match('/<svg\b/i', $contents) !== 1) {
            return false;
        }

        return preg_match('/<script\b|\son[a-z]+\s*=|<foreignObject\b|<!ENTITY|javascript:/i', $contents) !== 1;
    }

    /**
     * @throws InvalidFavicon
     */
    private function decode(string $sourcePath): \GdImage
    {
        $contents = (string) @file_get_contents($sourcePath);

        // getimagesize() reads the header: false means "not a raster image I know", which
        // is the answer for a text file and for a broken one alike.
        if (@getimagesize($sourcePath) === false) {
            throw InvalidFavicon::unsupportedType();
        }

        $image = @imagecreatefromstring($contents);

        if ($image === false) {
            throw InvalidFavicon::unreadable();
        }

        return $image;
    }

    private function slug(string $instance): string
    {
        return preg_replace('/[^a-z0-9_-]/', '-', strtolower($instance)) ?? 'instance';
    }
}
