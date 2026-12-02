<?php

declare(strict_types=1);

namespace Credentia\Shared\Infrastructure\Translation;

use Credentia\Shared\Application\Translation\TranslatesMessages;
use Illuminate\Contracts\Translation\Translator;

/**
 * The translator every call site already uses, behind the application's port: an
 * override row wins over the shipped sentence, so a customer rewrites an error
 * message in the translations table instead of in a deploy.
 */
final readonly class LangMessages implements TranslatesMessages
{
    public function __construct(private Translator $translator) {}

    public function trans(string $key): string
    {
        $sentence = $this->translator->get($key);

        return is_string($sentence) ? $sentence : $key;
    }
}
