<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Every translation key the code asks for, read out of the code itself.
 *
 * The lang files decide which keys exist and the parity test keeps nl and en on the same
 * set; what neither of them can see is a key the code asks for that is in *neither* file.
 * That is the hole this closes: `__('panel.trainees.name')` on a page whose lang file has
 * no such entry renders as `panel.trainees.name` - a raw key on a screen, which is exactly
 * the failure the parity test waved through, because two files can agree on not having a
 * key.
 *
 * Two kinds of call site, and they are not treated the same:
 *
 * - a key written out in full is checked: it has to be in every shipped locale;
 * - a key assembled at runtime (`__('panel.colour.'.$name)`, `__($key)`) cannot be read
 *   statically, so it is an entry in a list with a written reason. The list is checked
 *   both ways: an unlisted call site fails, and a listed one the code no longer makes
 *   fails too, so the list cannot rot into a pile of entries nobody reads.
 *
 * The same shape as `ContentLint`: pure functions on text, so a test can feed them a
 * planted mistake and see the rule catch it instead of only ever meeting clean files.
 */
final class TranslationKeyUsage
{
    /**
     * The calls whose first argument is a key: the two helpers, the two Blade directives,
     * and the facade. A method call (`$messages->trans($key)`) is not here on purpose: it
     * passes a key somebody else already wrote down.
     */
    private const CALLS = ['__(', 'trans(', 'trans_choice(', '@lang(', '@choice(', 'Lang::get(', 'Lang::choice('];

    /** Where first-party copy lives. `vendor/` ships its own keys and is not ours to fix. */
    private const ROOTS = ['app', 'resources', 'src', 'routes', 'database'];

    /**
     * Every key per file it is asked for in.
     *
     * @return array{keys: array<string, list<int>>, dynamic: list<array{expression: string, prefix: string, line: int}>}
     */
    public static function usages(string $source): array
    {
        $source = self::withoutComments($source);

        $keys = [];
        $dynamic = [];

        foreach (self::CALLS as $call) {
            $offset = 0;

            while (($at = strpos($source, $call, $offset)) !== false) {
                $offset = $at + strlen($call);

                // A Blade directive and the facade are not namespaced calls: only the two
                // function names need the "is the character before it a name" question.
                if (($call === '__(' || $call === 'trans(' || $call === 'trans_choice(') && ! self::isCallStart($source, $at)) {
                    continue;
                }

                $argument = self::argumentAt($source, $offset);
                $line = substr_count(substr($source, 0, $at), "\n") + 1;

                if ($argument === null) {
                    continue;
                }

                [$literal, $prefix, $complete, $expression] = $argument;

                if ($complete) {
                    $keys[$literal][] = $line;

                    continue;
                }

                $dynamic[] = ['expression' => $expression, 'prefix' => $prefix, 'line' => $line];
            }
        }

        // A key can be handed to Filament without `__()` around it: `->label('panel.x')`
        // reads like an identifier to every other lint this repository has, and renders as
        // the key on the page. Only a dotted, lower-case argument counts; a column name or
        // a CSS class is not a key.
        foreach (self::filamentArgument($source) as $key => $line) {
            $keys[$key][] = $line;
        }

        return ['keys' => $keys, 'dynamic' => $dynamic];
    }

    /**
     * The key of every `__()`-style call, whether the key exists or not, keyed per file.
     *
     * @param  array<string, string>  $sources  relative path => file contents
     * @return array<string, array{keys: array<string, list<int>>, dynamic: list<array{expression: string, prefix: string, line: int}>}>
     */
    public static function usagesIn(array $sources): array
    {
        $usages = [];

        foreach ($sources as $path => $source) {
            $found = self::usages($source);

            if ($found['keys'] !== [] || $found['dynamic'] !== []) {
                $usages[$path] = $found;
            }
        }

        return $usages;
    }

    /**
     * Everything wrong with the keys this code asks for, as one list: every missing key
     * names every call site, so a fix is a list and not a hunt.
     *
     * @param  array<string, string>  $sources  relative path => file contents
     * @param  array<string, array<string, string>>  $shipped  locale => key => sentence
     * @param  list<array{file: string, expression: string, reason: string}>  $allowed
     * @return list<string>
     */
    public static function problems(array $sources, array $shipped, array $allowed = []): array
    {
        $problems = [];
        $sites = [];

        foreach (self::usagesIn($sources) as $path => $usage) {
            foreach ($usage['keys'] as $key => $lines) {
                foreach ($lines as $line) {
                    $sites[$key][] = $path.':'.$line;
                }
            }
        }

        foreach ($sites as $key => $where) {
            $missing = array_values(array_filter(
                array_keys($shipped),
                static fn (string $locale): bool => ! array_key_exists($key, $shipped[$locale]),
            ));

            if ($missing === []) {
                continue;
            }

            $problems[] = '"'.$key.'" is asked for at '.implode(', ', $where)
                .' and '.self::missingSentence($missing).' - a page renders the key itself.';
        }

        return array_merge($problems, self::dynamicProblems(self::usagesIn($sources), $shipped, $allowed));
    }

    /**
     * The lang files' own keys, per locale, read straight from the files.
     *
     * The test hands in what the application already ships (`ShippedTranslations`); this is
     * here so `problems()` can be fed a planted set without booting anything.
     *
     * @param  list<string>  $locales
     * @return array<string, array<string, string>>
     */
    public static function shippedIn(string $langPath, array $locales): array
    {
        $shipped = [];

        foreach ($locales as $locale) {
            $keys = [];

            foreach (glob($langPath.'/'.$locale.'/*.php') ?: [] as $file) {
                /** @var array<array-key, mixed> $values */
                $values = require $file;

                $keys += self::flatten($values, basename($file, '.php'));
            }

            $shipped[$locale] = $keys;
        }

        return $shipped;
    }

    /**
     * The first-party files that ask for a key: relative path => contents.
     *
     * @return array<string, string>
     */
    public static function sourcesIn(string $root): array
    {
        $sources = [];

        foreach (self::ROOTS as $directory) {
            $base = $root.'/'.$directory;

            if (! is_dir($base)) {
                continue;
            }

            $walk = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS));

            foreach ($walk as $file) {
                /** @var \SplFileInfo $file */
                if (! $file->isFile() || ! preg_match('/\.php$/', $file->getFilename())) {
                    continue;
                }

                $path = $file->getPathname();
                $sources[ltrim(str_replace($root, '', $path), '/')] = (string) file_get_contents($path);
            }
        }

        ksort($sources);

        return $sources;
    }

    /**
     * The source with every comment blanked out, newlines kept so line numbers still point
     * at the line a person opens.
     *
     * A docblock that mentions `__(` is a docblock, not a call site: the first version of
     * this scan reported the translator's own documentation as an uncheckable key.
     */
    public static function withoutComments(string $source): string
    {
        $out = '';
        $length = strlen($source);
        $cursor = 0;

        while ($cursor < $length) {
            $char = $source[$cursor];

            foreach ([['{{--', '--}}'], ['/*', '*/'], ['//', "\n"]] as [$open, $close]) {
                if (substr($source, $cursor, strlen($open)) !== $open) {
                    continue;
                }

                $end = strpos($source, $close, $cursor + strlen($open));
                $stop = $end === false ? $length : $end + strlen($close);

                if ($close === "\n") {
                    $stop = strpos($source, "\n", $cursor) === false ? $length : (int) strpos($source, "\n", $cursor);
                }

                $out .= (string) preg_replace('/[^\n]/', ' ', substr($source, $cursor, $stop - $cursor));
                $cursor = $stop;

                continue 2;
            }

            if ($char === "'" || $char === '"') {
                $string = self::stringAt($source, $cursor);

                $out .= $string;
                $cursor += strlen($string);

                continue;
            }

            $out .= $char;
            $cursor++;
        }

        return $out;
    }

    /**
     * @param  array<string, array{keys: array<string, list<int>>, dynamic: list<array{expression: string, prefix: string, line: int}>}>  $usages
     * @param  array<string, array<string, string>>  $shipped
     * @param  list<array{file: string, expression: string, reason: string}>  $allowed
     * @return list<string>
     */
    private static function dynamicProblems(array $usages, array $shipped, array $allowed): array
    {
        $problems = [];
        $listed = [];

        foreach ($allowed as $entry) {
            if (trim($entry['reason']) === '') {
                $problems[] = 'the allowlist entry for '.$entry['file'].' \''.$entry['expression'].'\' has no reason;'
                    .' a runtime key is only allowed when the sentence says why it cannot be written out.';
            }

            $listed[$entry['file'].'|'.$entry['expression']] = true;
        }

        $seen = [];

        foreach ($usages as $path => $usage) {
            foreach ($usage['dynamic'] as $dynamic) {
                $id = $path.'|'.$dynamic['expression'];
                $seen[$id] = true;

                if (! isset($listed[$id])) {
                    $problems[] = $path.':'.$dynamic['line'].' builds a key at runtime, which no scan can check:'
                        .' '.$dynamic['expression'].' - it needs a line in the allowlist with a written reason.';
                }

                // A literal prefix is half a key the file does ship: `__('panel.colour.'.$name)`
                // is not checkable, but "no `panel.colour.*` key exists at all" is a typo, and
                // it is the typo that reads as a raw prefix on the page.
                if ($dynamic['prefix'] !== '') {
                    $empty = [];

                    foreach ($shipped as $locale => $keys) {
                        foreach (array_keys($keys) as $key) {
                            if (str_starts_with($key, $dynamic['prefix'])) {
                                continue 2;
                            }
                        }

                        $empty[] = $locale;
                    }

                    if ($empty !== []) {
                        $problems[] = $path.':'.$dynamic['line'].' builds a key from the prefix \''
                            .$dynamic['prefix'].'\' and '.self::missingSentence($empty).' under it.';
                    }
                }
            }
        }

        foreach (array_keys($listed) as $id) {
            if (isset($seen[$id])) {
                continue;
            }

            [$path] = explode('|', $id, 2);

            $problems[] = 'the allowlist names '.$id.' but that call site is gone; drop the entry.';
        }

        return $problems;
    }

    /**
     * "is in neither lang/nl nor lang/en", or "is missing from lang/en" when only one file
     * lacks the key: the second case is the parity test's territory, and the sentence has to
     * say which file it is about.
     *
     * @param  list<string>  $locales
     */
    private static function missingSentence(array $locales): string
    {
        $files = array_map(static fn (string $locale): string => 'lang/'.$locale, $locales);

        if (count($files) === 1) {
            return 'is missing from '.$files[0];
        }

        $last = array_pop($files);

        return 'is in neither '.implode(', ', $files).' nor '.$last;
    }

    /**
     * `__(`, not `foo__(`, not `->trans(` and not `function trans(`.
     *
     * The last two are the two ways `trans(` appears in this codebase without asking for a
     * key: the message port is declared once and called through an object, and both read
     * like a translation call to a scan that only looks at the name.
     */
    private static function isCallStart(string $source, int $at): bool
    {
        $before = $at === 0 ? '' : $source[$at - 1];

        if ($before !== '' && preg_match('/[A-Za-z0-9_$\\\\>]/', $before) === 1) {
            return false;
        }

        return preg_match('/\\bfunction\\s+$/', substr($source, max(0, $at - 12), min(12, $at))) !== 1;
    }

    /**
     * The first argument of a call, from just after its `(`.
     *
     * @return array{0: string, 1: string, 2: bool, 3: string}|null
     *                                                              the literal (or the prefix), the prefix, whether the literal is the whole argument,
     *                                                              and a readable form of what was written
     */
    private static function argumentAt(string $source, int $offset): ?array
    {
        $length = strlen($source);
        $cursor = $offset;

        while ($cursor < $length && ctype_space($source[$cursor])) {
            $cursor++;
        }

        if ($cursor >= $length) {
            return null;
        }

        $quote = $source[$cursor];

        if ($quote !== "'" && $quote !== '"') {
            return [self::expressionAt($source, $cursor), '', false, self::expressionAt($source, $cursor)];
        }

        $cursor++;
        $literal = '';

        while ($cursor < $length) {
            $char = $source[$cursor];

            if ($char === '\\') {
                $literal .= $source[$cursor + 1] ?? '';
                $cursor += 2;

                continue;
            }

            if ($char === $quote) {
                $cursor++;

                break;
            }

            $literal .= $char;
            $cursor++;
        }

        $rest = $cursor;
        $expression = self::expressionAt($source, $offset);

        // `'key'.$x` is a prefix and a variable; `'key'` on its own is a key.
        if (($source[$rest] ?? '') === '.') {
            return [$literal, $literal, false, $expression];
        }

        return [$literal, '', true, $expression];
    }

    /**
     * The call's first argument as it was written: up to the `,` or `)` that closes it, at
     * the call's own depth, with quoted literals skipped so a bracket inside a string does
     * not end it early.
     *
     * Exactly the argument, and not the line it sits on: this string is what the allowlist
     * matches on, and an entry that changes because the next line was edited is an entry
     * nobody trusts.
     */
    private static function expressionAt(string $source, int $offset): string
    {
        $length = strlen($source);
        $cursor = $offset;
        $depth = 0;

        while ($cursor < $length) {
            $char = $source[$cursor];

            if ($char === "'" || $char === '"') {
                $cursor += strlen(self::stringAt($source, $cursor));

                continue;
            }

            if ($char === '(' || $char === '[') {
                $depth++;
            } elseif ($char === ')') {
                if ($depth === 0) {
                    break;
                }

                $depth--;
            } elseif ($char === ']') {
                $depth--;
            } elseif ($char === ',' && $depth === 0) {
                break;
            }

            $cursor++;
        }

        $expression = (string) preg_replace('/\s+/', ' ', substr($source, $offset, $cursor - $offset));

        return rtrim(mb_substr($expression, 0, 90));
    }

    /**
     * Keys handed straight to a Filament label: `->label('panel.x')` with no `__()` around it.
     *
     * @return array<string, int>
     */
    private static function filamentArgument(string $source): array
    {
        $methods = 'label|heading|placeholder|helperText|hint|tooltip|description|subheading'
            .'|modalHeading|modalDescription|emptyStateHeading|emptyStateDescription'
            .'|searchPlaceholder|title|columnLabel|confirmation|buttonLabel|successNotificationTitle';

        preg_match_all('/(?:->|::)(?:'.$methods.')\(\s*\'([a-z][a-z0-9_]*\.[a-z0-9_.]+)\'/', $source, $matches, PREG_OFFSET_CAPTURE);

        $found = [];

        foreach ($matches[1] as $match) {
            $found[$match[0]] = substr_count(substr($source, 0, $match[1]), "\n") + 1;
        }

        return $found;
    }

    /** A quoted literal copied verbatim, `//` in a URL and all. */
    private static function stringAt(string $source, int $offset): string
    {
        $quote = $source[$offset];
        $cursor = $offset + 1;
        $length = strlen($source);

        while ($cursor < $length) {
            if ($source[$cursor] === '\\') {
                $cursor += 2;

                continue;
            }

            if ($source[$cursor] === $quote) {
                return substr($source, $offset, $cursor - $offset + 1);
            }

            $cursor++;
        }

        return substr($source, $offset);
    }

    /**
     * A nested lang file as dot keys, the same shape the override table uses.
     *
     * @param  array<array-key, mixed>  $values
     * @return array<string, string>
     */
    private static function flatten(array $values, string $prefix = ''): array
    {
        $flat = [];

        foreach ($values as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;

            if (is_array($value)) {
                $flat += self::flatten($value, $path);

                continue;
            }

            $flat[$path] = is_scalar($value) ? (string) $value : '';
        }

        return $flat;
    }
}
