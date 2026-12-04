<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Domain\Checklist;

/**
 * The task list inside a lesson body, read out of the markdown.
 *
 * GitHub-flavoured markdown writes a task item as `- [ ] text` or `- [x] text`. A body
 * is authored once and read by everyone, so this class only reads: it turns the list
 * into items with keys, and it takes those lines back out of the body, because the page
 * renders the checklist itself - as real checkboxes, whose ticks belong to one learner -
 * and a second, read-only copy of the same three items underneath is two lists where
 * the author wrote one.
 *
 * Only top-level items are lifted: a task item nested under another one stays in the
 * body as the author's own formatting, and it is not tickable.
 */
final readonly class ChecklistTasks
{
    /** A list marker, the box, and the text after it. Up to three spaces is still top level. */
    private const ITEM = '/^ {0,3}[-*+][ \t]+\[(?<mark>[ xX])\][ \t]+(?<text>\S.*)$/';

    /**
     * @return list<ChecklistItem>
     */
    public static function parse(string $body): array
    {
        $items = [];

        foreach (preg_split('/\R/', $body) ?: [] as $line) {
            if (preg_match(self::ITEM, $line, $match) !== 1) {
                continue;
            }

            // The pattern asks for a non-space after the box, so the text is never empty.
            $text = trim($match['text']);

            $items[] = new ChecklistItem(
                ChecklistItemKey::fromText($text),
                $text,
                $match['mark'] !== ' ',
            );
        }

        return $items;
    }

    /**
     * The same body without the top-level task items, for the page that renders them
     * itself. Every other line is left exactly as it was, byte for byte.
     */
    public static function withoutItems(string $body): string
    {
        $kept = [];

        foreach (preg_split('/\R/', $body) ?: [] as $line) {
            if (preg_match(self::ITEM, $line) === 1) {
                continue;
            }

            $kept[] = $line;
        }

        return implode("\n", $kept);
    }
}
