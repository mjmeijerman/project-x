<?php

declare(strict_types=1);

use App\Support\HtmlToMarkdown;
use App\Support\MarkdownRoundTrip;

/*
 * The conversion back from the visual editor, on its own.
 *
 * The panel stores markdown whichever mode typed it, so this is the half of the round trip
 * that can silently lose something: a tag it does not map, a table it flattens, a link it
 * drops. Each case below is one construct the toolbar can produce and the markdown that
 * renders it again.
 */

it('turns what the toolbar produces back into markdown', function (string $html, string $markdown): void {
    expect(HtmlToMarkdown::convert($html))->toBe($markdown);
})->with([
    'paragraph and bold' => ['<p>Dertig keer <strong>drukken</strong>.</p>', 'Dertig keer **drukken**.'],
    'italic' => ['<p><em>schuin</em></p>', '*schuin*'],
    'headings' => ['<h2>Kop</h2><h3>Kleine kop</h3>', "## Kop\n\n### Kleine kop"],
    'unordered list' => ['<ul><li>een</li><li>twee</li></ul>', "- een\n- twee"],
    'ordered list' => ['<ol><li>een</li><li>twee</li></ol>', "1. een\n2. twee"],
    'quote' => ['<blockquote><p>Let op.</p></blockquote>', '> Let op.'],
    'inline code' => ['<p><code>php -v</code></p>', '`php -v`'],
    'code block' => ['<pre><code class="language-bash">php -v</code></pre>', "```bash\nphp -v\n```"],
    'link' => ['<p><a href="https://example.com/docs">documentatie</a></p>', '[documentatie](https://example.com/docs)'],
    'table' => [
        '<table><thead><tr><th>commando</th><th>doet</th></tr></thead><tbody><tr><td>php -v</td><td>versie</td></tr></tbody></table>',
        "| commando | doet |\n| --- | --- |\n| php -v | versie |",
    ],
    'task list' => ['<ul><li><input type="checkbox" disabled> een</li><li><input type="checkbox" checked disabled> twee</li></ul>', "- [ ] een\n- [x] twee"],
    'nothing at all' => ['', ''],
]);

it('escapes text that would otherwise turn into markdown of its own', function (): void {
    // A lesson about multiplication is not a lesson with emphasis in it.
    expect(HtmlToMarkdown::convert('<p>2 * 3 * 4</p>'))->toBe('2 \* 3 \* 4');
});

it('keeps Dutch accents through the parser', function (): void {
    expect(HtmlToMarkdown::convert('<p>Eén à twee ü</p>'))->toBe('Eén à twee ü');
});

it('refuses the constructs the visual editor cannot write back', function (string $markdown): void {
    expect(MarkdownRoundTrip::refuses($markdown))->toBeTrue();
})->with([
    'raw html block' => ["Kijk.\n\n<div class=\"kaart\">inzet</div>"],
    'raw inline html' => ['Dertig <sup>2</sup> keer.'],
    'footnote' => ["Een noot.[^1]\n\n[^1]: de noot"],
    'merged table cell' => ['<table><tr><td colspan="2">breed</td></tr></table>'],
]);

it('accepts the markdown the editor does keep', function (string $markdown): void {
    expect(MarkdownRoundTrip::refuses($markdown))->toBeFalse();
})->with([
    'empty' => [''],
    'plain text' => ['Dertig keer drukken, twee keer beademen.'],
    'comparison' => ['Print 8.2 of hoger, dus php -v < 8 telt niet.'],
    'heading and code' => ["## Kop\n\n```bash\nphp -v\n```"],
    'task list' => ["- [ ] een\n- [x] twee"],
]);
