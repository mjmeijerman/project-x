<?php

declare(strict_types=1);

namespace App\Http\Controllers\Learner;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Vakproef\Certification\Application\Query\FindLearnerCertificates;
use Vakproef\Shared\Domain\Id;

/**
 * "Mijn certificaten": the certificates this learner holds, each with a link to the
 * public check page. A revoked certificate stays in the list and says so - it exists,
 * and hiding it would make the check page the only honest place on the site.
 */
final readonly class MyCertificatesController
{
    public function __construct(private FindLearnerCertificates $certificates) {}

    public function index(Request $request): View
    {
        $learner = $request->user('trainee');

        return view('learner.certificates', [
            'certificates' => $this->certificates->forLearner(Id::fromString((string) $learner?->getAuthIdentifier())),
        ]);
    }
}
