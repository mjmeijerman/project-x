<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Http;

use Illuminate\Contracts\Filesystem\Factory as FilesystemManager;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Serves an uploaded logo rendition.
 *
 * The public disk is not linked into the web root (a deployment has no `storage:link`
 * step, and a symlink into a writable directory is a file-read waiting to happen), so
 * an uploaded logo is served by this controller instead. It serves exactly one shape
 * of file - a rendition under brand/<instance>/ - and nothing else: the route's own
 * constraints refuse any other name before the controller runs, and the extension
 * allow-list is the domain's.
 *
 * The files are immutable by construction: a new upload writes new pixels under the
 * same names, and the appearance row is what changes. A five-minute cache keeps a
 * re-upload visible without a hard refresh, which is worth more than a year of
 * staleness in the admin's own preview.
 *
 * One file here is not an image but a document: an uploaded SVG favicon. It is served
 * from this instance's own origin, so it gets a policy that forbids script, subresources
 * and navigation - the upload was already checked for script before it was stored, and
 * this is the header for whatever got through that check.
 */
final readonly class BrandLogoController
{
    private const MAX_BYTES = 524288;

    private const CACHE_SECONDS = 300;

    public function __construct(private FilesystemManager $filesystems) {}

    public function show(string $instance, string $file): Response
    {
        $path = sprintf('brand/%s/%s', $instance, $file);
        $disk = $this->filesystems->disk('public');

        if (! $disk->exists($path) || $disk->size($path) > self::MAX_BYTES) {
            throw new NotFoundHttpException;
        }

        $headers = [
            'Content-Type' => $this->contentType($file),
            'Content-Length' => (string) $disk->size($path),
            'Cache-Control' => sprintf('public, max-age=%d', self::CACHE_SECONDS),
            'X-Content-Type-Options' => 'nosniff',
        ];

        if (str_ends_with($file, '.svg')) {
            $headers['Content-Security-Policy'] = "default-src 'none'; style-src 'unsafe-inline'; sandbox";
        }

        return new Response((string) $disk->get($path), 200, $headers);
    }

    private function contentType(string $file): string
    {
        return match (pathinfo($file, PATHINFO_EXTENSION)) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            default => 'image/jpeg',
        };
    }
}
