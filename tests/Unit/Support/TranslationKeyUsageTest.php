<?php

declare(strict_types=1);

use Tests\Support\TranslationKeyUsage;

/*
 * The scan, fed the things that fool a scan.
 *
 * `TranslationKeyGuardTest` proves the tree is clean; a rule that has only ever met clean
 * files proves nothing, so every case here is text that breaks the rule or would break a
 * naive version of it. The three that bit this scan while it was being written: a docblock
 * that mentions `__(` is not a call, `function trans(string $key)` is a declaration, and a
 * key assembled from a literal prefix has to come back with the prefix attached, because
 * that prefix is the only half of the key that can be checked at all.
 */

it('reads a key out of every call that asks for one', function (): void {
    $source = <<<'PHP'
        <?php
        $a = __('panel.title');
        $b = trans('trainee.courses.title');
        $c = trans_choice('enrollment.count', 2);
        $d = __('catalog.lesson', ['name' => 'x']);
        PHP;
    expect(array_keys(TranslationKeyUsage::usages($source)['keys']))
        ->toEqualCanonicalizing(['panel.title', 'trainee.courses.title', 'enrollment.count', 'catalog.lesson'])
        ->and(TranslationKeyUsage::usages($source)['dynamic'])->toBe([]);
});

it('reads the Blade directives, which are not function calls', function (): void {
    $source = <<<'BLADE'
        <h1>@lang('trainee.title')</h1>
        <p>{{ __('app.tagline') }}</p>
        <span>@choice('enrollment.count', 3)</span>
        BLADE;
    expect(array_keys(TranslationKeyUsage::usages($source)['keys']))
        ->toEqualCanonicalizing(['trainee.title', 'app.tagline', 'enrollment.count']);
});

it('does not read a declaration, a method call or a name that ends in a call', function (): void {
    $source = <<<'PHP'
        <?php
        interface Messages { public function trans(string $key): string; }
        $sentence = $this->messages->trans($key);
        $mine = my__('not.a.key');
        $decorated = __harder('also.not.a.key');
        PHP;
    expect(TranslationKeyUsage::usages($source))->toBe(['keys' => [], 'dynamic' => []]);
});

it('does not read a comment, however much it looks like code', function (): void {
    $source = <<<'PHP'
        <?php
        /** Every call site benefits: __(), @lang and the shell all resolve through here. */
        /* __('panel.in.a.docblock') */
        // __('panel.in.a.line_comment')
        $real = __('panel.real');
        PHP;
    expect(array_keys(TranslationKeyUsage::usages($source)['keys']))->toBe(['panel.real']);
});

it('does not read a Blade comment', function (): void {
    $source = <<<'BLADE'
        {{-- __('panel.never') --}}
        <p>{{ __('panel.real') }}</p>
        BLADE;
    expect(array_keys(TranslationKeyUsage::usages($source)['keys']))->toBe(['panel.real']);
});

it('keeps a key that a URL in a string would have cut in half', function (): void {
    // `//` inside a string is not a comment; a scan that strips line comments first turns
    // this file into half a file and reports a key that is not there.
    $source = <<<'PHP'
        <?php
        $url = 'https://example.test//path';
        $label = __('panel.real');
        PHP;
    expect(array_keys(TranslationKeyUsage::usages($source)['keys']))->toBe(['panel.real']);
});

it('reports a literal prefix and the variable it is glued to', function (): void {
    $usages = TranslationKeyUsage::usages("<?php\n__('panel.colour.'.\$token);\n");

    expect($usages['keys'])->toBe([])
        ->and($usages['dynamic'][0]['prefix'])->toBe('panel.colour.')
        ->and($usages['dynamic'][0]['expression'])->toBe("'panel.colour.'.\$token")
        ->and($usages['dynamic'][0]['line'])->toBe(2);
});

it('reports a key that is a bare variable, and one built by a call', function (): void {
    $usages = TranslationKeyUsage::usages(<<<'PHP'
        <?php
        __($key);
        __(Feature::from($record->key)->label());
        PHP);

    expect($usages['dynamic'][0]['prefix'])->toBe('')
        ->and($usages['dynamic'][0]['expression'])->toBe('$key')
        ->and($usages['dynamic'][1]['expression'])->toBe('Feature::from($record->key)->label()');
});

it('reads a key handed straight to a Filament label', function (): void {
    // No `__()` around it: this renders the key on the page and looks like an identifier to
    // every other lint in this repository.
    $source = <<<'PHP'
        <?php
        TextColumn::make('name')->label('panel.table.name');
        TextColumn::make('email')->label(__('panel.table.email'));
        TextColumn::make('status')->label('Status');
        PHP;

    expect(array_keys(TranslationKeyUsage::usages($source)['keys']))
        ->toEqualCanonicalizing(['panel.table.name', 'panel.table.email']);
});

it('finds the line a person opens', function (): void {
    $usages = TranslationKeyUsage::usages("<?php\n\n\n__('panel.title');\n");

    expect($usages['keys']['panel.title'])->toBe([4]);
});

it('names every call site of one missing key, and every locale it is missing from', function (): void {
    $problems = TranslationKeyUsage::problems(
        [
            'app/One.php' => "<?php\n__('panel.gone');\n",
            'resources/views/two.blade.php' => "<p>{{ __('panel.gone') }}</p>",
        ],
        ['nl' => ['panel.kept' => 'Ja'], 'en' => ['panel.kept' => 'Yes']],
    );

    expect($problems)->toHaveCount(1)
        ->and($problems[0])->toBe(
            '"panel.gone" is asked for at app/One.php:2, resources/views/two.blade.php:1'
            .' and is in neither lang/nl nor lang/en - a page renders the key itself.',
        );
});

it('says which single locale a key is missing from', function (): void {
    $problems = TranslationKeyUsage::problems(
        ['app/One.php' => "<?php\n__('panel.only_nl');\n"],
        ['nl' => ['panel.only_nl' => 'Ja'], 'en' => []],
    );

    expect($problems[0])->toContain('and is missing from lang/en');
});

it('reports a runtime prefix no shipped key has, which is a group nobody wrote', function (): void {
    $problems = TranslationKeyUsage::problems(
        ['app/One.php' => "<?php\n__('panel.colour.'.\$token);\n"],
        ['nl' => ['panel.kept' => 'Ja'], 'en' => ['panel.kept' => 'Yes']],
        [['file' => 'app/One.php', 'expression' => "'panel.colour.'.\$token", 'reason' => 'Listed on purpose for this case.']],
    );

    expect($problems)->toHaveCount(1)
        ->and($problems[0])->toContain("builds a key from the prefix 'panel.colour.'")
        ->and($problems[0])->toContain('is in neither lang/nl nor lang/en');
});

it('reads a lang file as the dot keys the translator uses', function (): void {
    $root = sys_get_temp_dir().'/vakproef-key-guard-'.getmypid();

    mkdir($root.'/nl', 0777, true);
    mkdir($root.'/en', 0777, true);

    file_put_contents($root.'/nl/panel.php', "<?php\nreturn ['title' => 'Titel', 'tabs' => ['one' => 'Een', 'two' => 'Twee']];\n");
    file_put_contents($root.'/en/panel.php', "<?php\nreturn ['title' => 'Title', 'tabs' => ['one' => 'One']];\n");

    try {
        $shipped = TranslationKeyUsage::shippedIn($root, ['nl', 'en']);

        expect(array_keys($shipped['nl']))->toBe(['panel.title', 'panel.tabs.one', 'panel.tabs.two'])
            ->and(array_keys($shipped['en']))->toBe(['panel.title', 'panel.tabs.one']);

        // The nested file and the parity problem in one sentence: `panel.tabs.two` is in nl
        // and not in en, which the parity test owns; `panel.tabs.three` is in neither, which
        // this one does.
        $problems = TranslationKeyUsage::problems(
            ['app/One.php' => "<?php\n__('panel.tabs.two');\n__('panel.tabs.three');\n"],
            $shipped,
        );

        expect($problems)->toHaveCount(2)
            ->and($problems[0])->toContain('is missing from lang/en')
            ->and($problems[1])->toContain('is in neither lang/nl nor lang/en');
    } finally {
        array_map('unlink', glob($root.'/nl/*') ?: []);
        array_map('unlink', glob($root.'/en/*') ?: []);
        rmdir($root.'/nl');
        rmdir($root.'/en');
        rmdir($root);
    }
});

it('reports a key missing from both files it was asked to look at, not only the first', function (): void {
    // The bug this replaces: a check that stopped at the first locale it had a map for.
    $problems = TranslationKeyUsage::problems(
        ['app/One.php' => "<?php\n__('panel.gone');\n"],
        ['nl' => [], 'en' => [], 'de' => []],
    );

    expect($problems[0])->toContain('is in neither lang/nl, lang/en nor lang/de');
});
