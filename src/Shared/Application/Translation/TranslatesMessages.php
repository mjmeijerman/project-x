<?php

declare(strict_types=1);

namespace Credentia\Shared\Application\Translation;

/**
 * One translated sentence for a key, in the instance's language, through the same
 * override layer the panel and the shell use (ADR-0005).
 *
 * A port, not the framework's translator: the presenter that owns the domain error
 * catalogue is application code and gets its copy from here.
 */
interface TranslatesMessages
{
    public function trans(string $key): string;
}
