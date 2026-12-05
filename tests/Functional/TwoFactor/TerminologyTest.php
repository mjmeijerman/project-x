<?php

declare(strict_types=1);

/*
 * The words 2FA is allowed to use, in both languages.
 *
 * A person who is asked to "set up their second factor" has to translate a concept
 * before they can act; the thing in their hand is a code from an app or a code by
 * e-mail. So the words are a table (specs/pr-2fa-words.md): 2FA is the mechanism, a
 * 2FA-code is what you type, an authenticator-app is the app, 2FA-code per e-mail is
 * the mailed method and a herstelcode is a herstelcode. This test is the table, once,
 * in the only place a review can check it: the label a person reads.
 *
 * Four things it holds:
 *
 * 1. the table's words are where the table puts them, in nl and in en;
 * 2. the phrases it bans appear nowhere in lang/, resources/views/ or a mailable -
 *    read off the files, because a comment is a sentence an admin reads too;
 * 3. both locales carry the same keys, so a page cannot fall back to a raw key;
 * 4. no button or link label carries a parenthesis, because it is a label and not a
 *    footnote - the long form belongs in a lede, once per screen.
 */

/** The phrases the table bans, matched without case and inside a longer word. */
const BANNED_WORDS = ['tweede factor', 'second factor', 'twee-factor', '2-factor', 'totp'];

/**
 * Every file a person reads a sentence from: the two locales, the views and the five
 * mailables. Code comments in app/ and src/ are not on this list on purpose - a
 * developer may call the RFC by its name, a learner may not.
 *
 * @return list<string>
 */
function readableFiles(string $root): array
{
    $roots = ['lang/nl', 'lang/en', 'resources/views', 'src/Shared/Infrastructure/Mail', 'src/Trainee/Infrastructure/Mail'];
    $files = [];

    foreach ($roots as $relative) {
        $directory = $root.'/'.$relative;

        if (! is_dir($directory)) {
            continue;
        }

        $walker = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory));

        foreach ($walker as $file) {
            if ($file instanceof SplFileInfo && $file->isFile()) {
                $files[] = $file->getPathname();
            }
        }
    }

    sort($files);

    return $files;
}

/**
 * One language's strings, flattened to "group.key => sentence".
 *
 * @return array<string, string>
 */
function localeStrings(string $locale): array
{
    /** @var array<string, string> $flat */
    $flat = [];

    foreach ((array) glob(lang_path($locale).'/*.php') as $file) {
        $group = basename((string) $file, '.php');

        /** @var array<string, mixed> $lines */
        $lines = require $file;

        $walk = static function (array $nodes, string $prefix) use (&$walk, &$flat, $group): void {
            foreach ($nodes as $key => $value) {
                $name = $prefix === '' ? (string) $key : $prefix.'.'.$key;

                if (is_array($value)) {
                    $walk($value, $name);

                    continue;
                }

                $flat[$group.'.'.$name] = $value;
            }
        };

        $walk($lines, '');
    }

    ksort($flat);

    return $flat;
}

/**
 * The key tree of a locale, without its sentences: two locales compare equal on this.
 *
 * @return list<string>
 */
function localeKeys(string $locale): array
{
    return array_keys(localeStrings($locale));
}

it('says 2FA where the table says 2FA, in Dutch', function (): void {
    app()->setLocale('nl');

    expect(__('two_factor.challenge.title'))->toBe('2FA')
        ->and(__('two_factor.enrol.title'))->toBe('2FA instellen')
        ->and(__('two_factor.manage.title'))->toBe('2FA wijzigen')
        ->and(__('two_factor.panel.section'))->toBe('2FA')
        ->and(__('two_factor.panel.clear'))->toBe('2FA wissen');
});

it('says 2FA where the table says 2FA, in English', function (): void {
    app()->setLocale('en');

    expect(__('two_factor.challenge.title'))->toBe('2FA')
        ->and(__('two_factor.enrol.title'))->toBe('Set up 2FA')
        ->and(__('two_factor.manage.title'))->toBe('Change your 2FA')
        ->and(__('two_factor.panel.section'))->toBe('2FA')
        ->and(__('two_factor.panel.clear'))->toBe('Clear 2FA');
});

it('names the code, the app, the mail and the recovery code in Dutch', function (): void {
    app()->setLocale('nl');

    // What you type is a 2FA-code, everywhere it is asked for.
    expect(__('two_factor.challenge.code'))->toBe('2FA-code')
        ->and(__('two_factor.enrol.code'))->toBe('2FA-code')
        ->and(__('two_factor.manage.code'))->toContain('2FA-code')
        ->and(__('two_factor.challenge.failed'))->toContain('2FA-code');

    // The app on the phone is an authenticator-app; the mailed method is a 2FA-code
    // per e-mail; recovery is a herstelcode and stays one.
    expect(__('two_factor.enrol.app_title'))->toContain('authenticator-app')
        ->and(__('two_factor.challenge.lede_app'))->toContain('authenticator-app')
        ->and(__('two_factor.enrol.email_title'))->toBe('2FA-code per e-mail')
        ->and(__('two_factor.challenge.lede_email'))->toContain('2FA-code per e-mail')
        ->and(__('two_factor.recovery.title'))->toBe('Herstelcode');

    // The long form, once, in the lede of the enrolment screen and nowhere else.
    expect(__('two_factor.enrol.lede'))->toContain('2FA (tweestapsverificatie)');

    // The sentence a new account reads, in the table's words.
    expect(__('trainee.invitation.signed_in'))->toBe('Je account is aangemaakt. Stel daarna je 2FA in.')
        ->and(__('admin.set.signed_in'))->toBe('Je account is aangemaakt. Stel daarna je 2FA in.');
});

it('names the code, the app, the mail and the recovery code in English', function (): void {
    app()->setLocale('en');

    expect(__('two_factor.challenge.code'))->toBe('2FA code')
        ->and(__('two_factor.enrol.code'))->toBe('2FA code')
        ->and(__('two_factor.manage.code'))->toContain('2FA code')
        ->and(__('two_factor.challenge.failed'))->toContain('2FA code')
        ->and(__('two_factor.enrol.app_title'))->toContain('authenticator app')
        ->and(__('two_factor.challenge.lede_app'))->toContain('authenticator app')
        ->and(__('two_factor.enrol.email_title'))->toBe('2FA code by e-mail')
        ->and(__('two_factor.challenge.lede_email'))->toContain('2FA code by e-mail')
        ->and(__('two_factor.recovery.title'))->toBe('Recovery code')
        ->and(__('two_factor.enrol.lede'))->toContain('2FA (two-step verification)')
        ->and(__('trainee.invitation.signed_in'))->toBe('Your account is created. Then set up your 2FA.')
        ->and(__('admin.set.signed_in'))->toBe('Your account is created. Then set up your 2FA.');
});

it('never prints a banned phrase where a person reads it', function (): void {
    $banned = [];
    $files = readableFiles(base_path());

    expect($files)->not->toBeEmpty();

    foreach ($files as $file) {
        $contents = (string) file_get_contents($file);

        foreach (BANNED_WORDS as $phrase) {
            if (str_contains(mb_strtolower($contents), $phrase)) {
                $banned[] = $phrase.' in '.str_replace(base_path().'/', '', $file);
            }
        }
    }

    expect($banned)->toBe([]);
});

it('carries the same keys in both locales, so no page falls back to a key', function (): void {
    $dutch = localeKeys('nl');
    $english = localeKeys('en');

    expect($english)->toBe($dutch);
});

it('keeps a parenthesis out of every button and link label', function (): void {
    // The two-factor pages and the shell's way in: each of these renders as a button or
    // a link, so each is a label. The long form goes in a lede, once per screen.
    $labels = [
        'two_factor.challenge.submit',
        'two_factor.challenge.resend',
        'two_factor.recovery.submit',
        'two_factor.recovery.link',
        'two_factor.recovery.back',
        'two_factor.enrol.app_choose',
        'two_factor.enrol.email_choose',
        'two_factor.enrol.confirm',
        'two_factor.enrol.codes_saved',
        'two_factor.enrol.back',
        'two_factor.manage.submit',
        'two_factor.panel.clear',
    ];

    foreach (['nl', 'en'] as $locale) {
        app()->setLocale($locale);

        foreach ($labels as $key) {
            $label = (string) __($key);

            expect($label)->not->toContain('(', $key.' ('.$locale.')')
                ->and($label)->not->toContain(')', $key.' ('.$locale.')');
        }
    }
});
