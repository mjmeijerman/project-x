<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Exception;

/**
 * A refusal that can name what the reader has to deal with first.
 *
 * A code alone resolves to one sentence ("the previous lesson comes first"); a refusal
 * that knows *which* lesson, or *which* question, carries that name here and the
 * presenter fills it into the same translated sentence. The placeholder names are the
 * ones the lang file uses, without the colon.
 *
 * An exception built without its context returns an empty array, so nothing that has no
 * name to give can leave a placeholder on a page.
 */
interface RefusalDetails
{
    /**
     * @return array<string, string> placeholder name => value
     */
    public function details(): array;
}
