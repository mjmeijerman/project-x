<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * The rules a piece of course content has to obey, in one place, so the test asserts them on
 * every shipped file and the same function can be shown a planted mistake.
 *
 * A lint that only ever runs on clean files proves nothing: it passes on the day the rule is
 * written and says nothing about whether it would catch a violation tomorrow. Every rule here
 * has a case in `ContentLintTest` that feeds it text that breaks it.
 */
final class ContentLint
{
    /** Words that only appear in this project because of how it was made, never in a product. */
    private const FORBIDDEN = ['vacature', 'sollicitatie', 'gesprek', 'eppix', 'opdrachtgever'];

    /** Dutch words that mean an English file was translated by leaving half of it alone. */
    private const DUTCH_STOPWORDS = ['het', 'een', 'niet', 'van'];

    /**
     * The three headings a lesson file carries, per locale.
     *
     * The seeder reads these exact words to find a lesson's text, so a lesson translated
     * sentence by sentence but not heading by heading loses its whole body: the seeder
     * finds no "Uitleg" in an English file and the course cannot be published. That was a
     * real failure, found by the seeder test rather than by this lint - which is why the
     * lint checks it now.
     */
    private const LESSON_HEADINGS = [
        'nl/' => ['## Wat je hier leert', '## Uitleg', '## Klaar als'],
        'en/' => ['## What you learn here', '## Explanation', '## When you are done'],
    ];

    /**
     * Every problem in every shipped file, as `path: sentence`.
     *
     * @return list<string>
     */
    public static function problemsInTree(string $root): array
    {
        $problems = [];

        foreach (self::files($root) as $path) {
            $relative = ltrim(str_replace($root, '', $path), '/');

            foreach (self::problemsIn($relative, (string) file_get_contents($path)) as $problem) {
                $problems[] = $relative.': '.$problem;
            }
        }

        return $problems;
    }

    /**
     * @return list<string>
     */
    public static function problemsIn(string $relativePath, string $text): array
    {
        $prose = self::withoutCode($text);
        $problems = [];

        if (preg_match('/(?<![\p{L}])(het\s+het|de\s+de|een\s+een|the\s+the|a\s+a)(?![\p{L}])/iu', $prose) === 1) {
            $problems[] = 'doubled article';
        }

        if (self::isEnglish($relativePath)) {
            foreach (self::DUTCH_STOPWORDS as $word) {
                if (preg_match('/(?<![\p{L}])'.$word.'(?![\p{L}])/iu', $prose) === 1) {
                    $problems[] = 'Dutch word "'.$word.'" in an English file';

                    break;
                }
            }

            if (preg_match('/(?<![\p{L}])(I|my)(?![\p{L}])/u', $prose) === 1) {
                $problems[] = 'first person';
            }
        } elseif (preg_match('/(?<![\p{L}])(ik|mijn|mij)(?![\p{L}])/iu', $prose) === 1) {
            $problems[] = 'first person';
        }

        foreach (self::FORBIDDEN as $word) {
            if (preg_match('/(?<![\p{L}])'.$word.'/iu', $prose) === 1) {
                $problems[] = 'forbidden word "'.$word.'"';

                break;
            }
        }

        // The capstone lesson is allowed to name the capstone, and the manifest only repeats the
        // titles of the lessons it lists. A slug is a name, not a sentence, so it never counts.
        if ($relativePath !== 'manifest.json' && ! str_contains($relativePath, 'capstone') && preg_match('/(?<![\p{L}\-])eindproject/iu', $prose) === 1) {
            $problems[] = 'eindproject named outside the capstone lesson';
        }

        // A lesson that says where the code lives says something about one machine, not about
        // the subject: a checkout path and a GitHub link are the two shapes it takes. The old
        // repository identifier that used to sit in this pattern is now read tree-wide by
        // tests/Arch/NoLegacyNameTest.php, which is the guard that can spell it in parts.
        if (preg_match('#(/home/|github\.com)#i', $prose) === 1) {
            $problems[] = 'repository path';
        }

        foreach (self::LESSON_HEADINGS as $prefix => $headings) {
            if (! str_starts_with($relativePath, $prefix)) {
                continue;
            }

            foreach ($headings as $heading) {
                if (! str_contains($text, $heading)) {
                    $problems[] = 'lesson section heading "'.ltrim($heading, '# ').'" is missing';
                }
            }
        }

        return $problems;
    }

    private static function isEnglish(string $relativePath): bool
    {
        return str_starts_with($relativePath, 'en/')
            || str_starts_with($relativePath, 'questions/en/')
            || str_starts_with($relativePath, 'exam/en');
    }

    /**
     * Code samples and markdown links carry words the rules are not about: a `curl` URL with a
     * Dutch slug, a variable named `$job`. Only the prose is linted.
     */
    private static function withoutCode(string $text): string
    {
        $text = (string) preg_replace('/```.*?```/s', ' ', $text);

        return (string) preg_replace('/`[^`]*`/', ' ', $text);
    }

    /**
     * @return list<string>
     */
    private static function files(string $root): array
    {
        $found = [];

        foreach (['*.json', 'nl/*.md', 'en/*.md', 'questions/nl/*.json', 'questions/en/*.json', 'exam/*.json'] as $pattern) {
            foreach (glob($root.'/'.$pattern) ?: [] as $path) {
                $found[] = $path;
            }
        }

        sort($found);

        return $found;
    }
}
