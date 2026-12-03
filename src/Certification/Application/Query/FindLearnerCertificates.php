<?php

declare(strict_types=1);

namespace Vakproef\Certification\Application\Query;

use Vakproef\Shared\Domain\Id;

/**
 * Port: the certificates one learner holds, newest first.
 *
 * It takes the learner id the session already proved, so a page can never be asked for
 * somebody else's list.
 */
interface FindLearnerCertificates
{
    /**
     * @return list<LearnerCertificate>
     */
    public function forLearner(Id $learnerId): array;
}
