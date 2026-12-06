<?php

declare(strict_types=1);

use Tests\Support\TranslationKeyUsage;
use Vakproef\Shared\Application\Translation\ShippedTranslations;
use Vakproef\Shared\Domain\Translation\Locale;

/*
 * The other half of the fence the parity test cannot close.
 *
 * `TranslationOverrideTest` proves nl and en carry the same keys, and it is right to: two
 * files that agree are one fix away from a page with no sentence. What it cannot see is a
 * key the *code* asks for and neither file has, because two files agreeing on not having a
 * key is exactly what it asserts. That is how three `panel.trainees.*` keys reached the
 * trainee table: `__()` renders the key itself rather than throwing, so the panel showed
 * `panel.trainees.impersonate` on a button and every test stayed green.
 *
 * This test asks the code. Every `__()`, `trans()`, `trans_choice()`, `@lang`, `@choice`
 * and `Lang::get` in app/, resources/, src/, routes/ and database/ is read for its key,
 * the key is looked up in every shipped locale, and every key that is in none of them is
 * reported with every call site - so the fix is a list, not a hunt through the tree.
 *
 * A key assembled at runtime cannot be read at all. Those are not silently skipped: each
 * one is an entry in the list below with a sentence saying why it cannot be written out,
 * and the list is checked in both directions, so an entry the code no longer makes fails
 * as surely as a call site nobody listed. Where the runtime part hangs off a literal prefix
 * (`'panel.colour.'.$token`) the prefix is checked too: at least one shipped key has to
 * start with it, which catches the group that was renamed or never written.
 *
 * The scanner itself is `Tests\Support\TranslationKeyUsage`, and it has fed-on-broken-text
 * tests of its own in `tests/Unit/Support/TranslationKeyUsageTest.php`: a lint that only
 * ever sees clean files proves nothing.
 */

/**
 * The keys this instance ships, per locale, from the files themselves.
 *
 * @return array<string, array<string, string>>
 */
function keyGuardShippedKeys(): array
{
    $shipped = app(ShippedTranslations::class);
    $byLocale = [];

    foreach (Locale::SHIPPED as $locale) {
        $byLocale[$locale] = $shipped->forLocale(Locale::fromString($locale));
    }

    return $byLocale;
}

/**
 * The keys no static scan can see, each with the reason it has to be built at runtime.
 *
 * One entry is one call site, turned into a sentence: `file`, the expression as it is
 * written in the code, and why. A reason is not a formality - it is the thing that makes
 * an exception reviewable, and an entry with an empty one is a failure of this test.
 *
 * @return list<array{file: string, expression: string, reason: string}>
 */
function keyGuardRuntimeKeys(): array
{
    return [
        // The appearance page's tabs and colour pickers. Both lists live in ThemeTokens, one
        // key per member, and the page walks the list instead of naming each field twice.
        [
            'file' => 'app/Filament/Pages/AppearanceSettings.php',
            'expression' => "'panel.mode.'.\$mode",
            'reason' => 'The mode is a ThemeTokens::MODES value and the lang file carries one panel.mode.* key per mode; the tab is drawn from the list, not written out per mode.',
        ],
        [
            'file' => 'app/Filament/Pages/AppearanceSettings.php',
            'expression' => "'panel.colour.'.\$token",
            'reason' => 'The token is one of ThemeTokens::SURFACE_TOKENS or BRAND_COLOURS, so the label and its helper text are two keys per token and the picker is drawn once for all of them.',
        ],
        [
            'file' => 'app/Filament/Pages/AppearanceSettings.php',
            'expression' => "'panel.colour.'.\$token.'_where'",
            'reason' => 'The same token set again, for the helper text that says where the colour shows up; the two keys are written together because they are read together.',
        ],

        // A feature row's name and description come from the Feature enum, which is the
        // list of features; the panel draws whatever the enum returns.
        [
            'file' => 'app/Filament/Pages/FeatureSettings.php',
            'expression' => 'Feature::from($record->key)->label()',
            'reason' => 'The key is the one the Feature enum returns for the row being drawn, so the enum is the list and a case without a sentence is caught where the enum is defined.',
        ],
        [
            'file' => 'app/Filament/Pages/FeatureSettings.php',
            'expression' => 'Feature::from($record->key)->description()',
            'reason' => 'The same enum, the second of the two sentences it carries per feature.',
        ],

        // `$key` is composed one line above the call, from a literal prefix and the state
        // the row stores; the fallback for an unnamed state is the state itself.
        [
            'file' => 'app/Filament/Support/PanelRows.php',
            'expression' => '$key',
            'reason' => 'The key is composed immediately above the call as "panel.status.".$state, and the badge deliberately falls back to the stored state for a state nobody has named yet.',
        ],

        // Refusals name the locales and the fields that are incomplete.
        [
            'file' => 'app/Filament/Support/TranslationRefusal.php',
            'expression' => "'catalog.locale.'.\$locale",
            'reason' => 'The locales come from Locale::SHIPPED, and the refusal lists whichever of them the content is missing in.',
        ],
        [
            'file' => 'app/Filament/Support/TranslationRefusal.php',
            'expression' => "'catalog.content_field.'.\$refusal->field()",
            'reason' => 'The field is the ContentField case the domain refused on, so the field list is the enum and the sentence is one key per case.',
        ],

        // The specimen frame the admin looks at, in the mode being edited.
        [
            'file' => 'app/Http/Controllers/AppearanceSpecimenController.php',
            'expression' => "'panel.mode.'.\$mode",
            'reason' => 'The mode arrives as a route segment, checked against ThemeTokens::MODES before the frame is drawn.',
        ],

        // The shell's two preference switches, each drawn once per value in a list.
        [
            'file' => 'resources/views/components/shell/preferences.blade.php',
            'expression' => "'app.language_code.'.\$locale",
            'reason' => 'The switch loops over Locale::SHIPPED, so the title of each button is the language code of the locale being drawn.',
        ],
        [
            'file' => 'resources/views/components/shell/preferences.blade.php',
            'expression' => "'app.'.\$option",
            'reason' => 'The switch loops over ThemeTokens::MODES plus `system`, and names each option with app.<mode>: one button per member, and a member without a sentence reads as its own name.',
        ],

        // The specimen sheet a tab embeds: the same token and mode lists, in a view.
        [
            'file' => 'resources/views/filament/appearance-specimen.blade.php',
            'expression' => "'panel.mode.'.\$mode",
            'reason' => 'The specimen is drawn in the mode the tab is editing, which is one of ThemeTokens::MODES.',
        ],
        [
            'file' => 'resources/views/filament/appearance-specimen.blade.php',
            'expression' => "'panel.colour.'.\$token",
            'reason' => 'The swatch list walks ThemeTokens::SURFACE_TOKENS and BRAND_COLOURS and names each token in the admin\'s language.',
        ],
        [
            'file' => 'resources/views/filament/appearance-specimen.blade.php',
            'expression' => "'panel.colour.'.\$token.'_where'",
            'reason' => 'The second sentence per token: where that colour shows up on the page, so "which one is the border" is a look and not a guess.',
        ],
        [
            'file' => 'resources/views/filament/appearance-specimen.blade.php',
            'expression' => "'panel.shape.density_'.\$tokens->density",
            'reason' => 'The density is one of ThemeTokens::DENSITIES, and the specimen says which one it is drawn in.',
        ],

        // The panel's own language switch.
        [
            'file' => 'resources/views/filament/locale-switch.blade.php',
            'expression' => "'panel.language.'.\$locale",
            'reason' => 'One button per Locale::SHIPPED, titled with the name of that language.',
        ],

        // The outbox page shows the vocabulary the outbox itself writes.
        [
            'file' => 'resources/views/filament/pages/outbox.blade.php',
            'expression' => "'outbox.event.'.\$message['event_name']",
            'reason' => 'The event name is what the row stored, so the suffix set is the vocabulary Outbox writes and a new event is a key added with the event.',
        ],
        [
            'file' => 'resources/views/filament/pages/outbox.blade.php',
            'expression' => "'outbox.status.'.\$message['status']",
            'reason' => 'The status is one of the four the outbox stores, read back from the row rather than chosen here.',
        ],

        // The translations screen groups keys by feature, one group per enum case.
        [
            'file' => 'src/Shared/Application/Translation/TranslationGroup.php',
            'expression' => "'panel.translations.group.'.\$this->value",
            'reason' => 'The suffix is the TranslationGroup case\'s own value, so the label of a group is one key per case and a new case is caught by TranslationGroupTest.',
        ],

        // A refused brand image: the sentence is the exception's own code.
        [
            'file' => 'src/Shared/Infrastructure/Theme/InvalidFavicon.php',
            'expression' => "''.\$this->key",
            'reason' => 'The key is this exception\'s own error code, and the empty literal is there only to make the concatenation a string; one sentence per refusal code in errors.php.',
        ],
        [
            'file' => 'src/Shared/Infrastructure/Theme/InvalidLogo.php',
            'expression' => "''.\$this->key",
            'reason' => 'The same shape for the logo: the exception carries its code and the sentence for that code is shipped, so a new refusal is a key in errors.php next to its code.',
        ],

        // An invitation that cannot be accepted says why, in the state's own words.
        [
            'file' => 'src/Trainee/Infrastructure/Http/InvitationAcceptanceController.php',
            'expression' => "'trainee.invitation.problem.'.\$invitation->state",
            'reason' => 'The state is the InvitationState the stored invitation is in, so the problem sentence is one key per case of that enum.',
        ],
        [
            'file' => 'src/Trainee/Infrastructure/Http/InvitationAcceptanceController.php',
            'expression' => "'trainee.invitation.problem.'.\$known->state",
            'reason' => 'The same enum again, for the code path that already looked the invitation up.',
        ],
    ];
}

it('asks for no key the lang files do not ship', function (): void {
    $problems = TranslationKeyUsage::problems(
        TranslationKeyUsage::sourcesIn(base_path()),
        keyGuardShippedKeys(),
        keyGuardRuntimeKeys(),
    );

    // One assertion, every problem: a missing key names every call site, so what a person
    // reads here is the list to work through.
    expect(implode("\n", $problems))->toBe('');
});

it('fails on a key that is in neither locale, and names every call site', function (): void {
    // The shape of the bug this guard exists for. `panel.trainees.impersonate` is asked for
    // twice in the trainee table and shipped in no locale on main: the button said
    // `panel.trainees.impersonate` and every test passed, because nl and en agreed.
    $key = 'panel.trainees.impersonate';

    $shipped = keyGuardShippedKeys();

    expect($shipped['nl'])->toHaveKey($key)
        ->and($shipped['en'])->toHaveKey($key);

    foreach (array_keys($shipped) as $locale) {
        unset($shipped[$locale][$key]);
    }

    $problems = TranslationKeyUsage::problems(
        TranslationKeyUsage::sourcesIn(base_path()),
        $shipped,
        keyGuardRuntimeKeys(),
    );

    // One problem for the key, however many places ask for it: the fix is one entry per
    // locale, and the call sites are there so nobody has to grep for them.
    expect($problems)->toHaveCount(1)
        ->and($problems[0])->toContain('"'.$key.'" is asked for at ')
        ->and($problems[0])->toContain('app/Filament/Resources/TraineeResource.php:')
        ->and($problems[0])->toContain('is in neither lang/nl nor lang/en');
});

it('refuses a key built at runtime that is on no allowlist', function (): void {
    $problems = TranslationKeyUsage::problems(
        ['app/Example.php' => "<?php\n\n\$label = __('panel.mode.'.\$mode);\n"],
        keyGuardShippedKeys(),
    );

    expect(implode("\n", $problems))->toContain(
        'app/Example.php:3 builds a key at runtime, which no scan can check: \'panel.mode.\'.$mode',
    );
});

it('lets a runtime key through when the list names it and says why', function (): void {
    $allowed = [[
        'file' => 'app/Example.php',
        'expression' => "'panel.mode.'.\$mode",
        'reason' => 'The test hands this in on purpose: the list is what makes a runtime key reviewable.',
    ]];

    $problems = TranslationKeyUsage::problems(
        ['app/Example.php' => "<?php\n\n\$label = __('panel.mode.'.\$mode);\n"],
        keyGuardShippedKeys(),
        $allowed,
    );

    expect($problems)->toBe([]);
});

it('refuses an allowlist entry with no reason, and one the code no longer makes', function (): void {
    $problems = TranslationKeyUsage::problems(
        [],
        keyGuardShippedKeys(),
        [
            ['file' => 'app/Example.php', 'expression' => '$key', 'reason' => '  '],
            ['file' => 'app/Gone.php', 'expression' => '$gone', 'reason' => 'This entry is stale, which is what the test is about.'],
        ],
    );

    expect(implode("\n", $problems))
        ->toContain('the allowlist entry for app/Example.php \'$key\' has no reason')
        ->toContain('the allowlist names app/Gone.php|$gone but that call site is gone');
});

it('reads the files it claims to read', function (): void {
    $sources = TranslationKeyUsage::sourcesIn(base_path());
    $usages = TranslationKeyUsage::usagesIn($sources);

    $keys = 0;
    $runtime = [];

    foreach ($usages as $path => $usage) {
        $keys += count($usage['keys']);

        foreach ($usage['dynamic'] as $dynamic) {
            // One entry per file and expression, not per call site: three tabs in one class
            // are three calls and one line of the allowlist.
            $runtime[$path.'|'.$dynamic['expression']] = true;
        }
    }

    // A scan that reads nothing passes everything: this is the check that the fence stands
    // where it says it stands, in the tree this instance actually ships.
    expect(count($sources))->toBeGreaterThan(500)
        ->and(count($usages))->toBeGreaterThan(80)
        ->and($keys)->toBeGreaterThan(600)
        ->and(count($runtime))->toBe(count(keyGuardRuntimeKeys()));
});

it('keeps a reason on every runtime key it allows', function (): void {
    // An exception nobody wrote down is an exception nobody can review.
    foreach (keyGuardRuntimeKeys() as $entry) {
        expect(strlen($entry['reason']))->toBeGreaterThan(40)
            ->and($entry['reason'])->toEndWith('.');
    }
});
