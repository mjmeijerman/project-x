<?php

declare(strict_types=1);

namespace Vakproef\Shared\Application\Translation;

/**
 * Which part of the product a translation key belongs to.
 *
 * A pure function of the key: no database, no container, no locale. That is what makes
 * it testable against the shipped files and what stops the translations page from
 * inventing a second, drifting answer to "which group is this in".
 *
 * The rules are prefixes, most specific first, because keys are named after the thing
 * they say and a parent prefix is sometimes a section while a child is a mail. Nothing
 * falls through silently: \TranslationGroup::Other is a group with a name, and a test
 * pins exactly which keys are in it, so a new key lands there loudly instead of quietly.
 */
enum TranslationGroup: string
{
    case Appearance = 'appearance';
    case Login = 'login';
    case Invitations = 'invitations';
    case Emails = 'emails';
    case Courses = 'courses';
    case Certificates = 'certificates';
    case Errors = 'errors';
    case Operations = 'operations';
    case Other = 'other';

    /**
     * Prefix => group, in the order they are tried. The first match wins, so
     * "trainee.invitation.subject" reaches Emails before "trainee.invitation" can
     * claim it for Invitations.
     *
     * @var array<string, self>
     */
    private const PREFIXES = [
        'trainee.mail' => self::Emails,
        'two_factor.mail' => self::Emails,
        'two_factor' => self::Login,
        'admin.reset' => self::Emails,
        'admin.invitation' => self::Invitations,
        'admin.set' => self::Invitations,
        'admin.' => self::Invitations,
        'app.password' => self::Login,
        'trainee.invitation.subject' => self::Emails,
        'trainee.invitation.salutation' => self::Emails,
        'trainee.invitation.intro' => self::Emails,
        'trainee.invitation.cta' => self::Emails,
        'trainee.invitation.expires' => self::Emails,
        'trainee.invitation.footer' => self::Emails,
        'trainee.invitation.ignore' => self::Emails,
        'trainee.invitation.signature' => self::Emails,
        'trainee.invitation' => self::Invitations,
        'catalog.invite' => self::Invitations,
        'errors' => self::Errors,
        'trainee.login' => self::Login,
        'password' => self::Login,
        'certification' => self::Certificates,
        'trainee.certificates' => self::Certificates,
        'outbox' => self::Operations,
        'panel.features' => self::Appearance,
        'panel.' => self::Appearance,
        'app.appearance' => self::Appearance,
        'app.language' => self::Appearance,
        'app.light' => self::Appearance,
        'app.dark' => self::Appearance,
        'app.system' => self::Appearance,
        'catalog' => self::Courses,
        'enrollment' => self::Courses,
        'trainee.courses' => self::Courses,
        'trainee.quiz' => self::Courses,
        'lesson_checklist' => self::Courses,
        'app.steps' => self::Courses,
    ];

    public static function of(string $key): self
    {
        foreach (self::PREFIXES as $prefix => $group) {
            if (str_starts_with($key, $prefix)) {
                return $group;
            }
        }

        return self::Other;
    }

    /**
     * The group's name as a person reads it, not as a key.
     *
     * The lookup lives here so every screen that offers a group filter says the same word;
     * it is still one string per group per locale, editable as a translation override.
     */
    public function label(): string
    {
        return __('panel.translations.group.'.$this->value);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $group) {
            $options[$group->value] = $group->label();
        }

        return $options;
    }

    /**
     * The shipped keys that belong to this group, so a filter and the label on a row
     * cannot disagree: both ask this class.
     *
     * @param  iterable<string>  $keys
     * @return list<string>
     */
    public function keysIn(iterable $keys): array
    {
        $mine = [];

        foreach ($keys as $key) {
            if (self::of($key) === $this) {
                $mine[] = $key;
            }
        }

        return array_values(array_unique($mine));
    }
}
