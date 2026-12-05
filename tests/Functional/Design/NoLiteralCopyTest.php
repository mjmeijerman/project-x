<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;

/*
 * Rule 5b: every visible word comes from lang/nl or lang/en (spec, "Rule 5b").
 *
 * A literal in a view is a sentence an instance cannot translate and an admin cannot
 * override; it is also the way a page ends up half Dutch, half English, which is exactly
 * what the operator saw. The rule was a line in a document, so this is the test that
 * makes it a fence: it reads the views and the panel classes and fails on a user-facing
 * string that is not `__()`.
 *
 * What counts as a user-facing string, and what does not:
 *
 * - text between tags is a sentence somebody reads; a dash or a middot is punctuation and
 *   is allowed, because "&middot;" is typography and not copy;
 * - a literal handed to `label()`, `helperText()`, `modalHeading()`, `placeholder()`,
 *   `Section::make()` and friends is copy;
 * - an identifier - `learner_name`, `two_factor_method`, `create` - is not: it is a key
 *   the framework uses, it has no capitals and no spaces, and translating it would break
 *   the schema;
 * - the shell's own stylesheet and scripts are not text a reader sees.
 */

/** @return list<string> The files the rule speaks about: the shell, the panel, HTTP adapters. */
function literalFiles(): array
{
    return array_values(array_map(
        static fn (SplFileInfo $file): string => $file->getPathname(),
        iterator_to_array(Finder::create()
            ->files()
            ->in([
                resource_path('views'),
                app_path('Filament'),
                app_path('Http'),
            ])
            ->name(['*.blade.php', '*.php'])
            ->notName(['styles.blade.php', 'icon-sprite.blade.php'])),
    ));
}

/** A string is copy when it holds a letter and is not an identifier. */
function literalIsCopy(string $value): bool
{
    $trimmed = trim($value);

    if (preg_match('/[a-zA-Z\x{00C0}-\x{024F}]{3,}/u', $trimmed) !== 1) {
        // No word in it: a dash in a table cell, an empty label, "×  ×" between two sizes.
        return false;
    }

    // An identifier - a column name, an action name, a CSS class - has no capitals and no
    // spaces. Translating it would break the thing it names.
    return preg_match('/^[a-z0-9_.\-]+$/', $trimmed) !== 1;
}

/** Everything from `@directive(` up to its closing paren, arguments and all. */
function literalStripDirectives(string $source): string
{
    $out = '';
    $length = strlen($source);

    for ($i = 0; $i < $length; $i++) {
        if ($source[$i] !== '@' || preg_match('/[a-zA-Z]/', $source[$i + 1] ?? '') !== 1) {
            $out .= $source[$i];

            continue;
        }

        $cursor = $i + 1;

        while ($cursor < $length && preg_match('/[a-zA-Z]/', $source[$cursor]) === 1) {
            $cursor++;
        }

        // Blade writes both `@if(` and `@if (`.
        while ($cursor < $length && ($source[$cursor] === ' ' || $source[$cursor] === "\t")) {
            $cursor++;
        }

        if (($source[$cursor] ?? '') !== '(') {
            // `@csrf`, `@endif`, `@else`: no arguments to drop, and the name goes with it.
            $i = $cursor - 1;

            continue;
        }

        $depth = 0;

        while ($cursor < $length) {
            if ($source[$cursor] === '(') {
                $depth++;
            } elseif ($source[$cursor] === ')') {
                $depth--;

                if ($depth === 0) {
                    $cursor++;
                    break;
                }
            }

            $cursor++;
        }

        $i = $cursor - 1;
    }

    return $out;
}

/** @return list<string> The PHP methods whose argument is read by a person, not by the framework. */
function literalMethods(): array
{
    return [
        'label', 'helperText', 'hint', 'placeholder', 'tooltip', 'description', 'heading',
        'subheading', 'modalHeading', 'modalDescription', 'modalSubmitActionLabel',
        'successNotificationTitle', 'emptyStateHeading', 'emptyStateDescription',
        'searchPlaceholder', 'columnLabel', 'confirmation', 'buttonLabel', 'title',
        'suffixAction', 'prefixAction', 'descriptionAbove', 'descriptionBelow', 'helper',
    ];
}

/** A Blade view as its text, with every echo, block and directive taken out. */
function literalTextOf(string $source): string
{
    $source = (string) preg_replace('/\{\{--.*?--\}\}/s', '', $source);
    $source = (string) preg_replace('/@php.*?@endphp/s', '', $source);
    $source = (string) preg_replace('/<script\b.*?<\/script>/s', '', $source);
    $source = (string) preg_replace('/<style\b.*?<\/style>/s', '', $source);
    $source = (string) preg_replace('/\{!!.*?!!\}/s', '', $source);
    $source = (string) preg_replace('/\{\{.*?\}\}/s', '', $source);
    $source = literalStripDirectives($source);

    return $source;
}

it('keeps a user-facing literal out of the views', function (): void {
    $offenders = [];

    foreach (literalFiles() as $path) {
        $source = (string) file_get_contents($path);

        if (! str_ends_with($path, '.blade.php')) {
            continue;
        }

        // What is left between tags is what a person reads: comments, echoes, php blocks,
        // scripts and directive arguments are not.
        $source = literalTextOf($source);

        preg_match_all('/>([^<>]+)</s', $source, $matches);

        foreach ($matches[1] ?? [] as $text) {
            // An entity is typography: "&middot;" is not a sentence.
            $text = (string) preg_replace('/&[a-zA-Z]+;/', '', $text);

            if (literalIsCopy($text)) {
                $offenders[] = $path.': '.trim((string) preg_replace('/\s+/', ' ', $text));
            }
        }
    }

    expect($offenders)->toBe([], "These strings are read by a person and live outside lang/:\n".implode("\n", $offenders));
});

it('keeps a user-facing literal out of the panel classes', function (): void {
    $offenders = [];

    foreach (literalFiles() as $path) {
        if (str_contains($path, '/views/') || ! str_contains($path, '.php')) {
            continue;
        }

        $source = (string) file_get_contents($path);

        // Comments in a class are for the next reader, not for the panel.
        $source = (string) preg_replace('!/\*.*?\*/!s', '', $source);
        $source = (string) preg_replace('!//[^\n]*!', '', $source);

        foreach (literalMethods() as $method) {
            preg_match_all('/->'.$method.'\(\s*([\'"])((?:\\\\.|(?!\1).)*)\1/s', $source, $matches);

            foreach ($matches[2] ?? [] as $value) {
                if (literalIsCopy($value)) {
                    $offenders[] = $path.': ->'.$method.'(\''.$value.'\')';
                }
            }
        }

        // `Section::make('Kop')` and `TextEntry::make('Bekijken')` are copy; the first
        // argument of most other make() calls is a field name.
        preg_match_all('/(Section|TextEntry|Placeholder|Fieldset)::make\(\s*([\'"])((?:\\\\.|(?!\2).)*)\2/s', $source, $matches);

        foreach ($matches[3] ?? [] as $value) {
            if (literalIsCopy($value)) {
                $offenders[] = $path.': ::make(\''.$value.'\')';
            }
        }
    }

    expect($offenders)->toBe([], "These strings are read by an admin and live outside lang/:\n".implode("\n", $offenders));
});

it('keeps a resource name out of the class that returns it', function (): void {
    // The names a resource answers with are not arguments to a method, so the scan above
    // walks past them: `getPluralModelLabel(): string { return 'Vertalingen'; }` put a
    // Dutch word in the English panel's navigation and nothing failed. A page name is
    // copy like any other, so the fence reads the return as well.
    $offenders = [];

    foreach (literalFiles() as $path) {
        if (str_contains($path, '/views/') || ! str_ends_with($path, '.php')) {
            continue;
        }

        $source = (string) preg_replace('!/\*.*?\*/!s', '', (string) file_get_contents($path));
        $source = (string) preg_replace('!//[^\n]*!', '', $source);

        preg_match_all(
            '/function\s+(get[A-Za-z]*Label|get[A-Za-z]*Title|getHeading|getSubheading)\s*\([^)]*\)\s*:[^{]*\{(.*?)\n    \}/s',
            $source,
            $methods,
            PREG_SET_ORDER,
        );

        foreach ($methods as $method) {
            preg_match_all('/return\s+([\'"])((?:\\\\.|(?!\1).)*)\1/s', $method[2] ?? '', $returns);

            foreach ($returns[2] ?? [] as $value) {
                if (literalIsCopy($value)) {
                    $offenders[] = $path.': return \''.$value.'\'';
                }
            }
        }
    }

    expect($offenders)->toBe([], "These page names are read by an admin and live outside lang/:\n".implode("\n", $offenders));
});

it('holds the rule over the files it claims to read', function (): void {
    $files = literalFiles();

    // A scan that reads nothing passes everything: this is the check that the fence is
    // standing where it says it stands.
    expect(count($files))->toBeGreaterThan(40)
        ->and(count(array_filter($files, static fn (string $path): bool => str_ends_with($path, '.blade.php'))))->toBeGreaterThan(30)
        ->and(count(array_filter($files, static fn (string $path): bool => str_contains($path, '/Filament/'))))->toBeGreaterThan(15);
});
