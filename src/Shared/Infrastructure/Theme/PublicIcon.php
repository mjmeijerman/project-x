<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Theme;

use Illuminate\Contracts\Filesystem\Factory as FilesystemManager;

/**
 * The one place an instance's tab icon becomes links, and the three states it may be in.
 *
 * One source for the panel, the learner shell, the plain pages and the certificate page
 * - the same reason PublicLogo exists for the wordmark. Two of those falling back
 * differently is exactly how a tab shows a wordmark while a bookmark shows nothing.
 *
 * The three states, in order, and never a silent fourth:
 *
 *   own      the admin uploaded a favicon: favicon-32/96/180.png, or the SVG they gave
 *   logo     no favicon: the logo's contained square renditions, as before this change
 *   default  no favicon and no logo: the icon the image ships with
 *
 * The state is returned as a word, not inferred by a view, because the appearance page
 * has to say out loud which of the three is in force ("Geen favicon geüpload: het logo
 * wordt gebruikt").
 */
final readonly class PublicIcon
{
    public const STATE_OWN = 'own';

    public const STATE_LOGO = 'logo';

    public const STATE_DEFAULT = 'default';

    /**
     * The largest stored file this route will serve.
     *
     * Not the upload ceiling: a raster favicon is 180 pixels of PNG and a stored one is
     * tens of kilobytes. It is the SVG that needs the room, because an SVG is served as
     * the document it was uploaded as - up to Raster::MAX_SVG_BYTES - and a file past
     * that is not something this class wrote.
     */
    private const MAX_BYTES = Raster::MAX_SVG_BYTES;

    private const FAVICON = '/^favicon-(32|96|180)\.png$/';

    private const DIRECTORY = '#^brand/[a-z0-9_-]+$#';

    public function __construct(
        private FilesystemManager $filesystems,
        private PublicLogo $logos,
    ) {}

    /**
     * Which of the three states this instance is in.
     */
    public function state(?string $icon, ?string $logo): string
    {
        return $this->resolve($icon, $logo)[0];
    }

    /**
     * Every link the head emits, in the order a browser reads them.
     *
     * PNG plus the sizes attribute, and no `.ico`: see FaviconRenditions for why. An SVG
     * favicon is one link with `sizes="any"`, and the touch icon then comes from the logo
     * if there is one - a phone's home screen needs a raster file, and an SVG cannot
     * become one without a renderer this image does not carry.
     *
     * @return list<array{rel: string, type: string, sizes: string|null, href: string}>
     */
    public function links(?string $icon, ?string $logo): array
    {
        return $this->resolve($icon, $logo)[1];
    }

    /**
     * The URL a panel puts in its own head - Filament takes one, and it is the tab icon.
     */
    public function url(?string $icon, ?string $logo): string
    {
        return $this->resolve($icon, $logo)[1][0]['href'];
    }

    /**
     * The three previews the appearance page shows, at the sizes they are really seen:
     * a tab, a bookmark tile at 2x, and a phone's home screen.
     *
     * @return list<array{label: string, size: int, href: string}>
     */
    public function previews(?string $icon, ?string $logo): array
    {
        [$state, $links] = $this->resolve($icon, $logo);
        $previews = [];

        foreach ([32 => 'tab', 96 => 'bookmark', 180 => 'phone'] as $size => $label) {
            $previews[] = [
                'label' => $label,
                'size' => $size,
                'href' => $this->hrefFor($state, $links, $size, $icon, $logo),
            ];
        }

        return $previews;
    }

    /**
     * The state and the links, resolved once.
     *
     * @return array{0: string, 1: list<array{rel: string, type: string, sizes: string|null, href: string}>}
     */
    private function resolve(?string $icon, ?string $logo): array
    {
        $own = $this->ownLinks($icon, $logo);

        if ($own !== []) {
            return [self::STATE_OWN, $own];
        }

        $fromLogo = $this->logoLinks($logo);

        if ($fromLogo !== []) {
            return [self::STATE_LOGO, $fromLogo];
        }

        // The icon the image ships with, so the tab is never blank and the server is never
        // asked for a file nobody uploaded.
        return [self::STATE_DEFAULT, [[
            'rel' => 'icon',
            'type' => 'image/x-icon',
            'sizes' => null,
            'href' => asset('favicon.ico'),
        ]]];
    }

    /**
     * The links for the favicon an admin uploaded, or nothing when there is none.
     *
     * @return list<array{rel: string, type: string, sizes: string|null, href: string}>
     */
    private function ownLinks(?string $icon, ?string $logo): array
    {
        $directory = $this->directoryOf($icon);

        if ($directory === null) {
            return [];
        }

        if (str_ends_with($icon ?? '', '.svg')) {
            $path = $directory.'/'.FaviconRenditions::SVG_NAME;

            if (! $this->exists($path)) {
                return [];
            }

            $links = [[
                'rel' => 'icon',
                'type' => 'image/svg+xml',
                'sizes' => 'any',
                'href' => route('brand.logo', ['instance' => basename($directory), 'file' => FaviconRenditions::SVG_NAME]),
            ]];

            // A phone's home screen needs a raster file; the logo has one.
            $touch = $this->logos->icon($logo, 180);

            if ($touch !== null) {
                $links[] = ['rel' => 'apple-touch-icon', 'type' => 'image/png', 'sizes' => '180x180', 'href' => $touch];
            }

            return $links;
        }

        $links = [];

        foreach (FaviconRenditions::SIZES as $size) {
            $href = $this->favicon($directory, $size);

            if ($href !== null) {
                $links[] = [
                    'rel' => $size === 180 ? 'apple-touch-icon' : 'icon',
                    'type' => 'image/png',
                    'sizes' => $size.'x'.$size,
                    'href' => $href,
                ];
            }
        }

        return $links;
    }

    /**
     * The logo's own square renditions: what the tab has shown since PR 17, and what an
     * instance that never uploads a favicon keeps showing.
     *
     * @return list<array{rel: string, type: string, sizes: string|null, href: string}>
     */
    private function logoLinks(?string $logo): array
    {
        $links = [];

        foreach (FaviconRenditions::SIZES as $size) {
            $href = $this->logos->icon($logo, $size);

            if ($href !== null) {
                $links[] = [
                    'rel' => $size === 180 ? 'apple-touch-icon' : 'icon',
                    'type' => 'image/png',
                    'sizes' => $size.'x'.$size,
                    'href' => $href,
                ];
            }
        }

        return $links;
    }

    /**
     * The href for one preview size: the icon in force, at that size.
     *
     * @param  list<array{rel: string, type: string, sizes: string|null, href: string}>  $links
     */
    private function hrefFor(string $state, array $links, int $size, ?string $icon, ?string $logo): string
    {
        foreach ($links as $link) {
            if ($link['sizes'] === $size.'x'.$size) {
                return $link['href'];
            }
        }

        // An SVG favicon has one link with `sizes="any"`: every preview shows that file.
        if ($state === self::STATE_OWN) {
            return $links[0]['href'];
        }

        // Nothing at this size (a logo too small for a 180px rendition): the shipped icon
        // rather than an upscaled one, and the preview says what the tab really gets.
        return $this->logos->icon($logo, $size)
            ?? ($this->directoryOf($icon) !== null ? $links[0]['href'] : asset('favicon.ico'));
    }

    /**
     * The directory the favicon files live in, or null when the stored path is not one
     * this instance may serve.
     *
     * The stored path is data, so it is checked the way a route parameter is: one
     * directory level under brand/, no traversal, nothing else.
     */
    private function directoryOf(?string $icon): ?string
    {
        if ($icon === null || ! str_starts_with($icon, 'brand/') || str_contains($icon, '..')) {
            return null;
        }

        $directory = dirname($icon);

        return preg_match(self::DIRECTORY, $directory) === 1 ? $directory : null;
    }

    private function favicon(string $directory, int $size): ?string
    {
        $file = sprintf('favicon-%d.png', $size);

        if (preg_match(self::FAVICON, $file) !== 1 || ! $this->exists($directory.'/'.$file)) {
            return null;
        }

        return route('brand.logo', ['instance' => basename($directory), 'file' => $file]);
    }

    private function exists(string $path): bool
    {
        $disk = $this->filesystems->disk('public');

        return $disk->exists($path) && $disk->size($path) <= self::MAX_BYTES;
    }
}
