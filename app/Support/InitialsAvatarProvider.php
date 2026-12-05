<?php

declare(strict_types=1);

namespace App\Support;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Filament\Support\Colors\Color;
use Filament\Support\Facades\FilamentColor;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Vakproef\Shared\Application\Appearance\CurrentAppearance;

/**
 * The panel's own avatar: the person's initials, in an SVG we draw and serve ourselves.
 *
 * Filament's default provider answers a URL at ui-avatars.com, which was fine until #50
 * gave every page a Content-Security-Policy naming this instance as the only origin:
 * `img-src 'self' data: blob:` blocks that URL, and the operator sees a broken image in
 * the top bar ("ingelogd als beheerder is de avatar foto kapot"). Naming the third party
 * in the policy would fix the picture by sending every admin's name to it on every page
 * render, which is the thing the policy was written to stop - so the picture moves here
 * instead: a `data:` URI, allowed by the policy as it stands, carrying no reference to
 * anything but its own bytes.
 *
 * The colour is the instance's own brand colour, read per render, so an admin who saves a
 * new primary gets the new avatar on the next page (a value captured at boot is the defect
 * the panel provider's other closures were written to avoid).
 *
 * Filament draws whatever this returns inside an `<img>`: it needs the whole picture in
 * the URI, and it must not need a network fetch, a font file or a stylesheet.
 */
final class InitialsAvatarProvider implements AvatarProvider
{
    /**
     * Filament passes the record it wants an avatar for; widening the signature to
     * `Authenticatable` is what its own UiAvatarsProvider does, so a user model that is
     * not Eloquent-shaped still resolves.
     */
    public function get(Model|Authenticatable $record): string
    {
        // A real photo, when someone gets one: `return url($record->avatar_url);` here.

        return $this->dataUri($this->initials(Filament::getUserName($record)));
    }

    /**
     * The rule Filament's default provider uses, minus the third party: the first letter
     * of each word, punctuation skipped, at most two - so "[SYSTEM] Admin" is "SA" and
     * "Jan van der Berg" is "JV". Uppercased because initials are read as capitals, which
     * is what the URL provider did for us.
     */
    private function initials(string $name): string
    {
        $initials = '';

        foreach (preg_split('/\s+/u', trim($name)) ?: [] as $segment) {
            // Leading punctuation is skipped before the first letter is taken: a service
            // account named "[SYSTEM] Beheer" must not become "[".
            $letters = preg_replace('/^[^\p{L}\p{N}]+/u', '', $segment) ?? '';

            if ($letters === '') {
                continue;
            }

            $initials .= mb_substr($letters, 0, 1);

            if (mb_strlen($initials) === 2) {
                break;
            }
        }

        return mb_strtoupper($initials);
    }

    /**
     * The two colours, from the token set and from nowhere else: the circle is this
     * instance's primary, and the letters are the readable colour that goes on top of it -
     * the same computed pair the shell paints its filled buttons with, so a pale primary
     * gets dark initials rather than invisible ones (a colour literal here is a colour an
     * admin cannot change and dark mode cannot reach, which tests/Arch/AppearanceRulesTest
     * refuses for the same reason).
     *
     * The gray Filament paints its own default avatar with is the fallback for a token set
     * that somehow arrives without a primary, so the picture is always a picture.
     *
     * @return array{0: string, 1: string} background, letters
     */
    private function colours(): array
    {
        $tokens = app(CurrentAppearance::class)->tokens();
        $variables = $tokens->variablesForMode($tokens->paletteMode());

        $background = $tokens->primary !== '' ? $tokens->primary : $this->gray();

        return [$background, $variables['--vakproef-on-primary']];
    }

    /**
     * Filament's own default avatar colour, shade 950 - the built-in palette stores it as
     * a hex string, and a palette registered as integers stores it packed.
     */
    private function gray(): string
    {
        $shade = FilamentColor::getColor('gray')[950] ?? Color::Gray[950];

        return is_int($shade) ? sprintf('#%06x', $shade) : Color::convertToHex($shade);
    }

    /**
     * One circle, the initials in white, nothing else: no `<image>`, no `href`, no font a
     * browser would have to fetch. The viewBox is the picture, so the CSS size Filament
     * gives the `<img>` decides how large it renders.
     */
    private function dataUri(string $initials): string
    {
        [$background, $letters] = $this->colours();

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 40 40" width="40" height="40">'
            .'<circle cx="20" cy="20" r="20" fill="'.$background.'"/>'
            .($initials === '' ? '' : '<text x="20" y="20" fill="'.$letters.'" font-family="ui-sans-serif, system-ui, sans-serif" font-size="16" font-weight="600" text-anchor="middle" dominant-baseline="central">'.$initials.'</text>')
            .'</svg>';

        // Two characters cannot travel in a URI unescaped: `#` starts a fragment, so the
        // SVG would end at the first colour, and `%` would make the next two characters
        // into an escape. Everything else is carried literally - `<` and `"` are escaped
        // by the attribute, and the browser un-escapes them before it parses the URI.
        return 'data:image/svg+xml,'.strtr($svg, ['%' => '%25', '#' => '%23']);
    }
}
