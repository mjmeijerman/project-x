<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Vakproef\Catalog\Domain\Exception\IncompleteTranslation;
use Vakproef\Shared\Domain\Exception\DomainRuleViolation;

/**
 * The refusal that says which field and which language, and opens the field.
 *
 * The domain message is for a log: "The course e6da631a-… has no title en, so this course
 * cannot be published" tells an admin what is wrong and not what to do about it, and the
 * id is not something a person types anywhere. The panel knows where the field lives, so
 * the sentence names the field and the language ("Deze cursus heeft nog geen titel in het
 * Engels.") and a link opens the page where that title is typed.
 *
 * Every other refusal is left exactly as the domain words it - this class decorates one
 * exception, it does not become a second place where refusals are written.
 */
final class TranslationRefusal
{
    private function __construct() {}

    public static function decorate(Notification $notification, DomainRuleViolation $refusal, string $url): Notification
    {
        if (! $refusal instanceof IncompleteTranslation) {
            return $notification;
        }

        return $notification
            ->title(self::sentence($refusal))
            ->actions([
                Action::make('fillIn')
                    ->label(__('catalog.publish_refusal.action'))
                    ->url($url),
            ]);
    }

    private static function sentence(IncompleteTranslation $refusal): string
    {
        $locales = array_map(
            static fn (string $locale): string => (string) __('catalog.locale.'.$locale),
            $refusal->locales(),
        );

        return (string) __('catalog.publish_refusal.incomplete', [
            'field' => __('catalog.content_field.'.$refusal->field()),
            'locale' => implode(', ', $locales),
        ]);
    }
}
