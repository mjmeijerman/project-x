<?php

declare(strict_types=1);

namespace Credentia\Certification\Infrastructure\Http;

use Credentia\Certification\Application\Query\CertificateView;
use Credentia\Certification\Application\Query\FindCertificate;
use Credentia\Certification\Domain\CertificateNumber;
use Credentia\Certification\Domain\Exception\InvalidCertificateNumber;
use Illuminate\Contracts\View\View;

/**
 * The page a third party opens with the number from the certificate.
 *
 * No login, no javascript, no PDF: a URL that prints correctly is what an employer can
 * check. An unknown number answers 404 rather than 410 - "does not exist" is the truth
 * for both a typo and a number that was never issued, and a withdrawn certificate is
 * not in that group: it still exists, and the page says so.
 */
final readonly class CertificatePageController
{
    public function __construct(private FindCertificate $certificates) {}

    public function show(string $number): View
    {
        $certificate = $this->certificate($number);

        return view('certificates.show', ['certificate' => $certificate]);
    }

    private function certificate(string $number): CertificateView
    {
        try {
            $certificateNumber = CertificateNumber::fromString($number);
        } catch (InvalidCertificateNumber) {
            abort(404);
        }

        $certificate = $this->certificates->byNumber($certificateNumber);

        if ($certificate === null) {
            abort(404);
        }

        return $certificate;
    }
}
