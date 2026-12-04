<?php

declare(strict_types=1);

use App\Filament\Pages\AppearanceSettings;
use App\Support\Markdown;
use Filament\Facades\Filament;
use Livewire\Livewire;

/*
 * Code in a lesson looks like code (spec, "Code in a lesson is drawn as code").
 *
 * Before this, a fenced block was set in the body typeface at the body size and read as
 * one more paragraph: a lesson about reading a value could show `$certificate->number()`
 * and a reader could not tell it from a sentence about it. The fix is in the shell's one
 * stylesheet, because the public shell, the learner shell and the panel's appearance
 * preview share it - three surfaces, one rule.
 *
 * The measure is not "some CSS exists" but "the markup the renderer emits is the markup
 * the stylesheet dresses": CommonMark writes `<pre><code class="language-php">`, so that
 * is what the sheet has to key off, and a fence with no language must stay plain.
 */

/** A string that has to be in another string, said without a regex. */
function codeHas(mixed $haystack, string $needle): bool
{
    return str_contains((string) $haystack, $needle);
}

beforeEach(function (): void {
    emptySharedSchema();
    app()->setLocale('nl');
    Filament::setCurrentPanel('admin');
});

it('renders a fence as a code block that names its language', function (): void {
    $html = Markdown::html("Een les.\n\n```php\n\$certificate = \$course->issue(\$learner);\n```\n");

    // The renderer's markup is the contract with the stylesheet: no wrapper of our own,
    // no second class to keep in sync.
    expect(codeHas($html, '<pre><code class="language-php">'))->toBeTrue()
        ->and(codeHas($html, '$certificate = $course-&gt;issue($learner);'))->toBeTrue();
});

it('dresses the code block and the inline word from the shell stylesheet', function (): void {
    $style = file_get_contents(resource_path('views/components/shell/styles.blade.php')) ?: '';

    // A block: its own surface, a border in the shell's border token, and a typeface that
    // is not the body's. Only tokens, so an instance's palette reaches the code too.
    expect(codeHas($style, '.vp pre'))->toBeTrue()
        ->and(codeHas($style, 'ui-monospace'))->toBeTrue()
        ->and(codeHas($style, 'var(--vakproef-border)'))->toBeTrue()
        // An inline word is a chip on the same baseline, and it may be a long path, so it
        // wraps instead of pushing the paragraph wider than the screen.
        ->and(codeHas($style, '.vp :not(pre) > code'))->toBeTrue()
        ->and(codeHas($style, 'overflow-wrap: anywhere'))->toBeTrue();

    // The label in the corner is the language the fence declared, drawn from the class
    // CommonMark wrote - not a class an author has to remember to add.
    foreach (['php', 'javascript', 'json', 'html', 'css', 'sql', 'sh', 'yaml', 'diff', 'markdown'] as $language) {
        expect(codeHas($style, "code[class*='language-".$language."']"))->toBeTrue();
    }
});

it('shows a real code block on the appearance page, so the sheet proves itself', function (): void {
    $html = Livewire::actingAs(anAdmin(), 'admin')
        ->test(AppearanceSettings::class)
        ->assertSee(__('panel.specimen.code'))
        ->assertSee(__('panel.specimen.code_help'))
        ->html();

    // Rendered through the same Markdown class a lesson goes through: the specimen is
    // evidence about lessons, not a hand-written mock-up.
    expect(codeHas((string) $html, '<pre><code class="language-php">'))->toBeTrue()
        ->and(codeHas((string) $html, '<code>composer test</code>'))->toBeTrue();
});

it('keeps a fence with no language plain, and never invents a label', function (): void {
    $style = file_get_contents(resource_path('views/components/shell/styles.blade.php')) ?: '';
    $html = Markdown::html("```\ngeen taal\n```\n");

    // A language nobody recognises (rust, text) or none at all gets no chip: a chip that
    // says "language-rust" is worse than no chip, and guessing is worse still.
    expect(codeHas($style, 'content: attr(class)'))->toBeFalse()
        ->and(codeHas($html, '<pre><code>'))->toBeTrue();
});
