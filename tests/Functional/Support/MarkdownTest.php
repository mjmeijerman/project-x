<?php

declare(strict_types=1);

use App\Support\HtmlToMarkdown;
use App\Support\Markdown;

/*
 * The renderer the learner page and the panel preview share.
 *
 * One class renders every body, so a lesson looks in the panel exactly as it looks to the
 * trainee, and the tests below pin what that means: task lists become boxes, other contexts
 * never become html, links out get rel="noopener".
 */

it('round trips a body it wrote itself', function (): void {
    $markdown = "## Kop\n\nDertig keer **drukken** en *beademen*.\n\n- een\n- twee\n\n```bash\nphp -v\n```";

    expect(HtmlToMarkdown::convert(Markdown::html($markdown)->toHtml()))->toBe($markdown);
});

it('renders a task list as disabled boxes, so the box is a fact and not a control', function (): void {
    $html = Markdown::html("- [ ] `php -v` print 8.2 of hoger\n- [x] `composer --version` print 2.x")->toHtml();

    expect(substr_count($html, 'type="checkbox"'))->toBe(2)
        ->and(substr_count($html, 'checked'))->toBe(1)
        ->and(substr_count($html, 'disabled'))->toBe(2);
});

it('strips html, so a pasted script is text and never markup', function (): void {
    $html = Markdown::html("<script>alert('x')</script>\n\n<style>body{display:none}</style>\n\nDertig keer drukken.")->toHtml();

    expect($html)->not->toContain('<script')
        ->and($html)->not->toContain('<style')
        ->and($html)->toContain('Dertig keer drukken.');
});

it('opens an external link in a new tab and says where it came from', function (): void {
    $html = Markdown::html('[documentatie](https://example.com/docs)')->toHtml();

    expect($html)->toContain('rel="noopener noreferrer"')
        ->and($html)->toContain('target="_blank"');
});

it('tells a heading with no text apart from a body that has some', function (): void {
    expect(Markdown::rendersToNothing('##'))->toBeTrue()
        ->and(Markdown::rendersToNothing('   '))->toBeTrue()
        ->and(Markdown::rendersToNothing('## Kop'))->toBeFalse();
});
