<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application\Exception;

use Vakproef\Shared\Application\Translation\TranslatesMessages;
use Vakproef\Shared\Domain\Exception\DomainRuleViolation;
use Vakproef\Shared\Domain\Exception\MissingResource;
use Vakproef\Shared\Domain\Exception\RefusalDetails;

/**
 * The one mapping from a domain exception to something a caller can read.
 *
 * A rule the caller broke is a 409, a resource the instance does not have is a 404,
 * and everything else is refused on purpose: an unknown exception keeps its 500 and
 * its stack trace, because a bug that arrives as a friendly sentence is a bug nobody
 * fixes. Both the HTTP handler and the panel's action wrapper ask this class, so the
 * panel and the API cannot drift into two sentences for one code.
 */
final readonly class DomainErrorPresenter
{
    private const KEY_PREFIX = 'errors.';

    public function __construct(private TranslatesMessages $messages) {}

    public function present(\Throwable $error): ?DomainError
    {
        return match (true) {
            $error instanceof DomainRuleViolation => $this->refusal($error),
            $error instanceof MissingResource => $this->describe($error, 404),
            default => null,
        };
    }

    /**
     * The refusal itself, for a caller that already knows the type and has no 500 to
     * fall through to: the panel's action wrapper.
     */
    public function refusal(DomainRuleViolation $refusal): DomainError
    {
        return $this->describe($refusal, 409);
    }

    private function describe(DomainRuleViolation|MissingResource $error, int $status): DomainError
    {
        $code = $error->errorCode();
        $sentence = $this->messages->trans(self::KEY_PREFIX.$code);

        // A refusal that knows which lesson or which question it is about replaces the
        // placeholder in the same shipped sentence. One sentence per code, one place
        // where the name goes in, and nothing that has no name leaves a placeholder.
        if ($error instanceof RefusalDetails) {
            $replace = [];

            foreach ($error->details() as $name => $value) {
                $replace[':'.$name] = $value;
            }

            if ($replace !== []) {
                $sentence = strtr($sentence, $replace);
            }
        }

        return new DomainError($code, $sentence, $status);
    }
}
