<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Vakproef\Shared\Application\Appearance\CurrentAppearance;
use Vakproef\Shared\Domain\Theme\ThemeTokens;

/*
 * The panel's avatar, and who draws it.
 *
 * The operator's words were "ingelogd als beheerder is de avatar foto kapot": Filament's
 * default provider answers a URL at ui-avatars.com, and the instance policy (#50) allows
 * `img-src 'self' data: blob:` - so the browser blocks the picture. The fix is not a wider
 * policy (that would post every admin's name to a third party on every render); it is an
 * avatar this instance draws itself, in a `data:` URI the policy already allows.
 *
 * What a test can hold: the markup the panel actually emits. The picture is a data URI
 * whose letters are the person's initials, whose colour is the saved brand colour, and
 * whose bytes point at nothing; the page carries the policy unchanged, and no host but
 * this instance appears in its `src`/`href` at all.
 */

beforeEach(function (): void {
    emptySharedSchema();
    Storage::fake('public');
    app()->setLocale('nl');
    Filament::setCurrentPanel('admin');
});

/**
 * The shipped token set with a few values replaced. Built from `toArray()`, so the keys
 * are the ones `fromArray()` reads back (per-mode overrides included).
 *
 * @param  array<string, mixed>  $values
 */
function avatarTokens(array $values = []): ThemeTokens
{
    return ThemeTokens::fromArray(array_merge(app(ThemeTokens::class)->toArray(), $values));
}

function withAvatarTokens(ThemeTokens $tokens): void
{
    app()->instance(ThemeTokens::class, $tokens);
    app()->forgetInstance(CurrentAppearance::class);
}

/**
 * Every avatar the page renders, decoded back to the SVG it stands for.
 *
 * The attribute is HTML-escaped by the template and percent-escaped by the provider, so
 * both layers come off before anything is asserted: what is pinned here is the picture a
 * browser gets, not the encoding that carries it.
 *
 * @return list<string>
 */
function avatarSvgs(string $html): array
{
    preg_match_all('/src="(data:image\/svg\+xml,[^"]*)"/', $html, $matches);

    return array_values(array_map(
        static fn (string $src): string => rawurldecode(html_entity_decode($src, ENT_QUOTES | ENT_HTML5)),
        $matches[1],
    ));
}

/**
 * The hosts the page's own `src` and `href` attributes point at, other than this instance.
 *
 * This is the policy's promise in markup form: `img-src 'self' data:` means no replaced
 * element may name another origin, and a page that does is one the policy breaks (or one
 * somebody widened the policy for). The credit in the panel's footer is the one exception
 * a page may carry - an anchor a reader follows, not an image the browser fetches - and
 * the test that uses this names it instead of filtering it out here.
 *
 * @return list<string>
 */
function foreignHosts(string $html): array
{
    preg_match_all('/(?:src|href)="([^"]*)"/', $html, $matches);

    $own = (string) parse_url((string) config('app.url'), PHP_URL_HOST);
    $hosts = [];

    foreach ($matches[1] as $url) {
        if (str_starts_with($url, 'data:') || str_starts_with($url, '#')) {
            continue;
        }

        $host = parse_url($url, PHP_URL_HOST);

        if (is_string($host) && $host !== '' && $host !== $own) {
            $hosts[] = $host;
        }
    }

    return array_values(array_unique($hosts));
}

it('draws the admin’s initials itself, from this instance’s own bytes', function (): void {
    $admin = anAdmin();
    $admin->update(['name' => 'Marieke Jansen']);

    $html = (string) $this->actingAs($admin, 'admin')->get('/admin')->assertOk()->getContent();
    $svgs = avatarSvgs($html);

    expect($svgs)->not->toBeEmpty();

    // The initials, by Filament's rule: first letter of each word, at most two.
    expect($svgs[0])->toContain('>MJ</text>')
        // And the brand colour the panel is configured with, read from the same place the
        // panel's own palette reads it.
        ->toContain('fill="'.app(CurrentAppearance::class)->tokens()->primary.'"')
        // One circle and one text node, nothing that points anywhere: no `<image>`, no
        // `href`, no font a browser would fetch.
        ->toContain('<circle')
        ->not->toContain('<image')
        ->not->toContain('href')
        ->not->toContain('xlink');

    // The third-party URL the policy blocks: gone from the page, not merely un-drawn.
    expect($html)->not->toContain('ui-avatars');

    // And nothing else on the page reaches for another origin either. The one foreign host
    // is the credit's, in the footer: an `<a href>` a reader may follow, never an element
    // the browser fetches, which is what `img-src 'self' data: blob:` speaks about. Named
    // rather than allowed by pattern - a second foreign host fails here as loudly as the
    // avatar URL did.
    expect(foreignHosts($html))->toBe(['markmeijerman.nl']);
});

it('skips the punctuation in a name, the way Filament’s own rule does', function (): void {
    $admin = anAdmin();
    $admin->update(['name' => '[SYSTEM] Beheer']);

    $svgs = avatarSvgs((string) $this->actingAs($admin, 'admin')->get('/admin')->assertOk()->getContent());

    expect($svgs[0])->toContain('>SB</text>');
});

it('paints the avatar in the saved brand colour, not in a shipped one', function (): void {
    $admin = anAdmin();

    withAvatarTokens(avatarTokens(['primary' => '#b3210f']));
    $saved = avatarSvgs((string) $this->actingAs($admin, 'admin')->get('/admin')->assertOk()->getContent())[0];

    withAvatarTokens(avatarTokens(['primary' => '#0b6e4f']));
    $other = avatarSvgs((string) $this->actingAs($admin, 'admin')->get('/admin')->assertOk()->getContent())[0];

    // A hardcoded colour survives both, which is exactly what fails here.
    expect($saved)->toContain('fill="#b3210f"')
        ->and($saved)->not->toContain('fill="#0b6e4f"')
        ->and($other)->toContain('fill="#0b6e4f"')
        ->and($other)->not->toContain('fill="#b3210f"');
});

it('serves the panel under the instance policy, unchanged, with the avatar inside it', function (): void {
    $response = $this->actingAs(anAdmin(), 'admin')->get('/admin')->assertOk();

    $policy = (string) $response->headers->get('Content-Security-Policy');

    // The avatar is a `data:` URI, so it fits the policy as written - and the policy is
    // the one the public pages carry too, not a second, wider copy for the panel.
    expect($policy)->toContain("img-src 'self' data: blob:")
        ->and($policy)->not->toContain('ui-avatars')
        ->and($policy)->toBe((string) $this->get('/login')->assertOk()->headers->get('Content-Security-Policy'))
        ->and(avatarSvgs((string) $response->getContent()))->not->toBeEmpty();
});
