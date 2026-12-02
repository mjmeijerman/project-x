<?php

declare(strict_types=1);

namespace Vakproef\Certification\Infrastructure\Http;

use Vakproef\Certification\Application\Query\FindCertificate;
use Vakproef\Certification\Domain\Certificate;
use Vakproef\Certification\Domain\Event\CertificateRevocationRequested;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Clock;
use Vakproef\Shared\Domain\Id;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Validates, authorises, dispatches exactly one intent event, and answers with the
 * certificate as it is now. A second revoke is refused by the aggregate, and PR 8's
 * mapping turns that refusal into a 409 with its code.
 */
final readonly class CertificateRevocationController
{
    public function __construct(
        private EventDispatcher $events,
        private FindCertificate $certificates,
        private Clock $clock,
    ) {}

    public function store(RevokeCertificateRequest $request, string $certificate): JsonResponse
    {
        Gate::authorize('revoke', Certificate::class);

        /** @var array{reason: string} $data */
        $data = $request->validated();

        $certificateId = Id::fromString($certificate);

        $this->events->dispatch(new CertificateRevocationRequested(
            Id::generate(),
            $this->clock->now(),
            $certificateId,
            $data['reason'],
        ));

        $view = $this->certificates->byId($certificateId);

        return new JsonResponse($view?->toArray(), $view === null ? 404 : 200);
    }
}
