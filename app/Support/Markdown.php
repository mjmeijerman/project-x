<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Lesson bodies are markdown written by an author.
 *
 * They are rendered here, once, with raw HTML stripped and unsafe links refused: the
 * shell prints the result, and a body can carry a heading and a code block and nothing
 * else - no tag, no script, no style.
 */
final class Markdown
{
    private function __construct() {}

    public static function html(?string $markdown): HtmlString
    {
        if ($markdown === null || trim($markdown) === '') {
            return new HtmlString('');
        }

        return new HtmlString(Str::markdown($markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]));
    }
}
