<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Exception;

/**
 * TENANT does not name an instance the deployment can boot as.
 *
 * There is no list of acceptable customers (ADR-0004): a name is data, so the only
 * things to refuse are a name that is absent and a name that is not a slug. Both
 * messages say which value is wrong and what a right one looks like, because the
 * person reading them is on the server, at 2am, with an environment file open.
 */
final class UnknownInstance extends \InvalidArgumentException implements DomainRuleViolation
{
    public static function missing(): self
    {
        return new self(
            'TENANT is empty: this deployment has no instance name. Set TENANT in its environment '
            .'to the customer\'s own name - lowercase letters, digits and dashes, for example vakproef1 - '
            .'because a deployment without a name would serve another customer\'s brand.',
        );
    }

    public static function malformed(string $value): self
    {
        return new self(sprintf(
            'TENANT="%s" is not an instance name: use lowercase letters, digits and single dashes, '
            .'starting and ending with a letter or a digit (for example vakproef1).',
            $value,
        ));
    }

    /**
     * @param  list<string>  $valid
     */
    public static function locale(string $slug, string $locale, array $valid): self
    {
        return new self(sprintf(
            'Instance "%s" declares locale "%s"; valid locales are: %s.',
            $slug,
            $locale,
            implode(', ', $valid),
        ));
    }

    public function errorCode(): string
    {
        return 'unknown_instance';
    }
}
