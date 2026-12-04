<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Account;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * The QR code, drawn on the server as an SVG and served as an image.
 *
 * Server-side on purpose: an authenticator app scans what the screen shows, and a
 * javascript bundle that draws it is a third-party script in the sign-in path, on a
 * page whose whole job is to be trustworthy. It is also the only way the code appears
 * without a template ever printing unescaped markup: the route answers
 * image/svg+xml, and the page carries an <img>.
 *
 * The margin is four modules, which is what the standard asks for, and the size is in
 * pixels of the viewBox - the CSS decides how large it renders.
 */
final readonly class QrCodeSvg
{
    private const SIZE = 240;

    private const MARGIN = 4;

    public function render(string $payload): string
    {
        $writer = new Writer(new ImageRenderer(
            new RendererStyle(self::SIZE, self::MARGIN),
            new SvgImageBackEnd,
        ));

        return $writer->writeString($payload);
    }
}
