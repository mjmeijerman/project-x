<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\HtmlString;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\ExternalLink\ExternalLinkExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\MarkdownConverter;

/**
 * Lesson bodies are markdown written by an author.
 *
 * They are rendered here, once, with raw HTML stripped and unsafe links refused: the
 * shell prints the result, and a body can carry a heading and a code block and nothing
 * else - no tag, no script, no style.
 *
 * The extension set is the whole contract, so the panel's preview renders through this
 * class and not through a copy of it: a construct the trainee sees is a construct the
 * author saw. Task lists are in the set because `- [ ]` is how an author writes a
 * checklist, and a literal `[ ]` on the page is the bug this list exists to prevent.
 */
final class Markdown
{
    private function __construct() {}

    public static function html(?string $markdown): HtmlString
    {
        if ($markdown === null || trim($markdown) === '') {
            return new HtmlString('');
        }

        return new HtmlString((string) self::converter()->convert($markdown));
    }

    /**
     * The text a reader ends up seeing, whitespace collapsed.
     *
     * The panel refuses a body that renders to nothing - a page of `#` and blank lines is
     * not a lesson - and this is the question "does anything reach the screen".
     */
    public static function plainText(?string $markdown): string
    {
        $text = html_entity_decode(strip_tags(self::html($markdown)->toHtml()), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/', ' ', $text) ?? '');
    }

    public static function rendersToNothing(?string $markdown): bool
    {
        return self::plainText($markdown) === '';
    }

    private static function converter(): MarkdownConverter
    {
        $environment = new Environment([
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 20,
            'external_link' => [
                // A link that leaves the site opens in a tab and cannot reach back
                // through window.opener; the host of this instance is the definition
                // of "leaves the site", so a link to ourselves stays an ordinary one.
                'internal_hosts' => [self::host()],
                'open_in_new_window' => true,
                'noopener' => 'external',
                'noreferrer' => 'external',
            ],
        ]);

        $environment->addExtension(new CommonMarkCoreExtension);
        // GitHub-flavoured markdown already brings the task-list extension, the table
        // extension and strikethrough - the set an author expects and the set the visual
        // editor's toolbar can produce.
        $environment->addExtension(new GithubFlavoredMarkdownExtension);
        $environment->addExtension(new ExternalLinkExtension);

        return new MarkdownConverter($environment);
    }

    private static function host(): string
    {
        $host = parse_url((string) config('app.url'), PHP_URL_HOST);

        return is_string($host) && $host !== '' ? $host : 'localhost';
    }
}
