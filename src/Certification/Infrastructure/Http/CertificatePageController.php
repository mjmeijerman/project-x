<?php

declare(strict_types=1);

namespace Vakproef\Certification\Infrastructure\Http;

use Illuminate\Http\Response;
use Vakproef\Certification\Application\Query\CertificateView;
use Vakproef\Certification\Application\Query\FindCertificate;
use Vakproef\Certification\Domain\CertificateReference;
use Vakproef\Certification\Domain\Exception\InvalidCertificateReference;

/**
 * The page a third party opens with the reference from the certificate.
 *
 * No login, no javascript, no PDF: a URL that prints correctly is what an employer can
 * check. An unknown reference answers 404 rather than 410 - "does not exist" is the truth
 * for a typo, a number-shaped string that was never issued and a reference that does not
 * exist alike, and the page must not confirm which of those it was. A withdrawn
 * certificate is not in that group: it still exists, and the page says so.
 *
 * The page carries a person's name and the reference is the only thing needed to reach it,
 * so it is also the one page that must never be indexed: X-Robots-Tag here, a robots meta
 * tag in the view, no anchor without rel="nofollow", and the route is throttled (30 a
 * minute per IP, 429 past it) so scanning is expensive and shows up in the logs as a
 * distinct status rather than as a hundred typos.
 */
final readonly class CertificatePageController
{
    public function __construct(private FindCertificate $certificates) {}

    public function show(string $number): Response
    {
        $certificate = $this->certificate($number);

        return response()
            ->view('certificates.show', ['certificate' => $certificate])
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    private function certificate(string $number): CertificateView
    {
        try {
            // Case-insensitive on the way in: a lowercase paste from a mail client
            // resolves to the same certificate.
            $reference = CertificateReference::fromString($number);
        } catch (InvalidCertificateReference) {
            abort(404);
        }

        $certificate = $this->certificates->byReference($reference);

        if ($certificate === null) {
            abort(404);
        }

        return $certificate;
    }
}
