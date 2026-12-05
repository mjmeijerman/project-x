<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Vakproef\Shared\Application\Appearance\CurrentAppearance;

/**
 * The avatar in the panel's user menu, drawn here instead of fetched from ui-avatars.com.
 *
 * Filament's default provider returns a URL at a third party: every panel page asked
 * that host for an image with the admin's initials in it. The page's own Content Security
 * Policy refuses the request (`img-src 'self' data: blob:`), so the menu showed a broken
 * image - and where the policy was looser, it would instead have told a stranger's server
 * who is signed in and when.
 *
 * Initials in a ring, as an inline SVG in a data URI: no request, nothing to block, and the
 * same picture whether or not the instance can reach the internet. The colour is the
 * instance's own brand colour and nothing is drawn behind the letters, so it reads on the
 * panel's light surface and its dark one without a second colour to guess wrong - and a
 * literal here would be a colour the admin cannot change (tests/Arch/AppearanceRulesTest).
 */
final class InitialsAvatarProvider implements AvatarProvider
{
    public function get(Model|Authenticatable $record): string
    {
        $theme = app(CurrentAppearance::class)->tokens();
        $brand = $theme->brandColour('primary', $theme->paletteMode());

        $svg = sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 40 40" role="img">'
            .'<circle cx="20" cy="20" r="18.5" fill="none" stroke="%1$s" stroke-width="2"/>'
            .'<text x="20" y="26" text-anchor="middle" font-family="system-ui, sans-serif" font-size="15" font-weight="600" fill="%1$s">%2$s</text>'
            .'</svg>',
            $brand,
            htmlspecialchars($this->initials(Filament::getNameForDefaultAvatar($record)), ENT_QUOTES | ENT_XML1),
        );

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    /**
     * One letter per word, at most two: "Anna de Vries" is "A V", not "ADV".
     *
     * Leading punctuation is skipped, so a service account named "[SYSTEM] Beheer" does
     * not become "[".
     */
    private function initials(string $name): string
    {
        $letters = [];

        foreach (preg_split('/\s+/', trim($name)) ?: [] as $word) {
            $clean = (string) preg_replace('/^[^\p{L}\p{N}]+/u', '', $word);

            if ($clean !== '') {
                $letters[] = mb_strtoupper(mb_substr($clean, 0, 1));
            }
        }

        return implode(' ', array_slice($letters, 0, 2));
    }
}
