<?php

declare(strict_types=1);

use Vakproef\Shared\Application\Translation\ShippedTranslations;
use Vakproef\Shared\Application\Translation\TranslationGroup;
use Vakproef\Shared\Domain\Translation\Locale;

/**
 * The grouping is a pure function of the key, and these are the assertions that keep it
 * honest against the files this instance actually ships.
 *
 * The one thing that would rot silently is a new key nobody classified: it would appear
 * under "Overig" and stay there. So "Overig" is not allowed to be a dumping ground - its
 * members are listed here by name, and a new key that lands in it fails this test.
 */

/** Every key this instance ships, in every locale. */
/**
 * @return list<string>
 */
function shippedTranslationKeys(): array
{
    $shipped = app(ShippedTranslations::class);
    $keys = [];

    foreach (Locale::SHIPPED as $locale) {
        foreach (array_keys($shipped->forLocale(Locale::fromString($locale))) as $key) {
            $keys[] = (string) $key;
        }
    }

    sort($keys);

    return array_values(array_unique($keys));
}

it('puts each part of the product in its own group', function (): void {
    expect(TranslationGroup::of('panel.appearance.title'))->toBe(TranslationGroup::Appearance)
        ->and(TranslationGroup::of('app.language'))->toBe(TranslationGroup::Appearance)
        ->and(TranslationGroup::of('trainee.login.failed'))->toBe(TranslationGroup::Login)
        ->and(TranslationGroup::of('trainee.invitation.title'))->toBe(TranslationGroup::Invitations)
        ->and(TranslationGroup::of('catalog.invite_submit'))->toBe(TranslationGroup::Invitations)
        ->and(TranslationGroup::of('trainee.invitation.subject'))->toBe(TranslationGroup::Emails)
        ->and(TranslationGroup::of('trainee.courses.withdraw'))->toBe(TranslationGroup::Courses)
        ->and(TranslationGroup::of('enrollment.title'))->toBe(TranslationGroup::Courses)
        ->and(TranslationGroup::of('certification.number'))->toBe(TranslationGroup::Certificates)
        ->and(TranslationGroup::of('trainee.certificates.empty'))->toBe(TranslationGroup::Certificates)
        ->and(TranslationGroup::of('errors.invitation_expired'))->toBe(TranslationGroup::Errors);
});

it('names a group for every key it ships, with nothing quietly in Overig', function (): void {
    $residual = TranslationGroup::Other->keysIn(shippedTranslationKeys());

    // The shell chrome and the front door's own sentences: they belong to no feature
    // area, and a ninth group for four strings would be a group nobody opens.
    $expected = [
        'app.admin',
        'app.courses_empty',
        'app.courses_title',
        'app.door_courses',
        'app.door_login',
        'app.health',
        'app.intro',
        'app.staff',
        'app.tagline',
        'trainee.shell.back_to_admin',
        'trainee.shell.certificates',
        'trainee.shell.courses',
        'trainee.shell.dark',
        'trainee.shell.footer',
        'trainee.shell.greeting',
        'trainee.shell.impersonating',
        'trainee.shell.language',
        'trainee.shell.light',
        'trainee.shell.mode',
        'trainee.shell.skip',
        'trainee.title',
    ];

    sort($expected);

    expect($residual)->toBe($expected);
});
