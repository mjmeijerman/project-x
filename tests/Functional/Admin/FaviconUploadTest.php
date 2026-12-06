<?php

declare(strict_types=1);

use App\Filament\Pages\AppearanceSettings;
use App\Models\AdminUser;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * The favicon is its own upload, and the tab has three honest states.
 *
 * The defect: the tab icon was derived from the wordmark, so an admin with a proper
 * square mark had nowhere to put it and everybody else got a 4:1 logo contained in a
 * square. PR 17 made the containment right; this change makes the upload right, and
 * keeps the containment as the fallback.
 *
 * Every assertion below names the link the page emits, because "the favicon works" is
 * not something a reader can check - the link set is.
 */

beforeEach(function (): void {
    emptySharedSchema();
    Storage::fake('public');
    app()->setLocale('nl');
    Filament::setCurrentPanel('admin');
});

/**
 * Uploads one file through the appearance page's own field and saves.
 */
function uploadIcon(AdminUser $admin, string $field, UploadedFile $file): void
{
    Livewire::actingAs($admin, 'admin')
        ->test(AppearanceSettings::class)
        ->set('data.'.$field, $file)
        ->call('save')
        ->assertHasNoFormErrors();
}

/**
 * The pixels of one stored rendition, as [width, height, colour at x=0,y=0].
 *
 * @return array{0: int, 1: int, 2: int}
 */
function renditionShape(string $path): array
{
    $absolute = Storage::disk('public')->path($path);
    $size = getimagesize($absolute);

    if ($size === false) {
        throw new RuntimeException('Not an image: '.$path);
    }

    $image = imagecreatefrompng($absolute);

    if ($image === false) {
        throw new RuntimeException('Cannot decode: '.$path);
    }

    $corner = imagecolorat($image, 0, 0);

    if ($corner === false) {
        throw new RuntimeException('Cannot read the corner pixel: '.$path);
    }

    return [$size[0], $size[1], $corner];
}

it('uses the uploaded square favicon in the tab, the bookmark and the home screen', function (): void {
    uploadIcon(anAdmin(), 'icon', UploadedFile::fake()->image('favicon.png', 512, 512));

    $html = (string) $this->get('/')->assertOk()->getContent();

    // Three links, at the three sizes a browser actually asks for: the tab, the
    // bookmark tile at 2x, and the phone's home screen.
    expect($html)->toContain('/brand/vakproef1/favicon-32.png')
        ->toContain('/brand/vakproef1/favicon-96.png')
        ->toContain('/brand/vakproef1/favicon-180.png')
        ->toContain('rel="apple-touch-icon"')
        ->toContain('sizes="180x180"')
        // The logo's own square rendition is no longer what the tab shows, and the
        // shipped icon is not asked for at all: one icon, not two candidates.
        ->not->toContain('/brand/vakproef1/icon-32.png')
        ->not->toContain('favicon.ico');

    // Served through the application, from the file the upload wrote: 32 pixels square.
    $this->get('/brand/vakproef1/favicon-32.png')
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png');

    [$width, $height] = renditionShape('brand/vakproef1/favicon-32.png');

    expect($width)->toBe(32)->and($height)->toBe(32);
});

it('contains a non-square favicon on the brand colour instead of stretching it', function (): void {
    // 4:1 in, and a primary that is not the upload's own colour, so the field the padding
    // occupies can be told apart from the pixels the image occupies.
    Livewire::actingAs(anAdmin(), 'admin')
        ->test(AppearanceSettings::class)
        ->set('data.primary', '#123456')
        ->set('data.icon', UploadedFile::fake()->image('wordmark.png', 800, 200))
        ->call('save')
        ->assertHasNoFormErrors();

    $padding = (0x12 << 16) | (0x34 << 8) | 0x56;

    foreach ([32, 96, 180] as $size) {
        [$width, $height, $corner] = renditionShape('brand/vakproef1/favicon-'.$size.'.png');

        // Square, at the size the link declares.
        expect($width)->toBe($size)->and($height)->toBe($size)
            // The field behind the image is the instance's brand colour, not white.
            ->and($corner)->toBe($padding);

        $image = imagecreatefrompng(Storage::disk('public')->path('brand/vakproef1/favicon-'.$size.'.png'));

        if ($image === false) {
            throw new RuntimeException('Cannot decode the '.$size.'px favicon.');
        }

        $top = $size;
        $bottom = -1;

        // Measure the drawn box down the middle column: a contained 4:1 image is a band
        // about a quarter of the square's height, centred. A stretched one would fill it.
        for ($y = 0; $y < $size; $y++) {
            if (imagecolorat($image, intdiv($size, 2), $y) === $padding) {
                continue;
            }

            $top = min($top, $y);
            $bottom = max($bottom, $y);
        }

        $band = $bottom - $top + 1;

        expect($band)->toBeGreaterThan(0)
            // Contained, not stretched: within a pixel of rounding, the band is 1/4.
            ->and(abs($band - $size / 4))->toBeLessThanOrEqual(2);

        imagedestroy($image);
    }
});

it('falls back from the favicon to the logo icon and then to the shipped icon', function (): void {
    $admin = anAdmin();

    // State 1: an uploaded favicon.
    uploadIcon($admin, 'icon', UploadedFile::fake()->image('favicon.png', 200, 200));

    expect((string) $this->get('/')->assertOk()->getContent())->toContain('/brand/vakproef1/favicon-32.png');

    // State 2: the favicon is removed and a logo is what is left, so the tab falls back
    // to the logo's contained square rendition - the state PR 17 shipped.
    uploadIcon($admin, 'logo', UploadedFile::fake()->image('logo.png', 800, 200));

    Livewire::actingAs($admin, 'admin')->test(AppearanceSettings::class)->call('removeIcon');

    $html = (string) $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('/brand/vakproef1/icon-32.png')
        ->toContain('/brand/vakproef1/icon-180.png')
        ->not->toContain('/brand/vakproef1/favicon-32.png');

    // The page says which state is in force, in words, next to the previews.
    $page = (string) $this->actingAs($admin, 'admin')->get('/admin/appearance')->assertOk()->getContent();

    expect($page)->toContain(__('panel.brand.favicon_state_logo'));

    // State 3: no favicon and no logo - the icon the image ships with.
    Livewire::actingAs($admin, 'admin')->test(AppearanceSettings::class)->call('removeLogo');

    $this->get('/')->assertOk()->assertSee('favicon.ico', false)->assertDontSee('/brand/vakproef1/icon-32.png', false);

    $page = (string) $this->actingAs($admin, 'admin')->get('/admin/appearance')->assertOk()->getContent();

    expect($page)->toContain(__('panel.brand.favicon_state_default'));
});

it('says that the admin favicon is in use when one is uploaded', function (): void {
    $admin = anAdmin();

    uploadIcon($admin, 'icon', UploadedFile::fake()->image('favicon.png', 512, 512));

    $page = (string) $this->actingAs($admin, 'admin')->get('/admin/appearance')->assertOk()->getContent();

    expect($page)->toContain(__('panel.brand.favicon_state_own'))
        // The previews are drawn at the sizes they are really seen, not scaled up.
        ->toContain(__('panel.brand.favicon_preview_tab'))
        ->toContain(__('panel.brand.favicon_preview_bookmark'))
        ->toContain(__('panel.brand.favicon_preview_phone'));
});

it('accepts an SVG favicon, serves it as an image, and keeps it out of the page as markup', function (): void {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32"><rect width="32" height="32" fill="#0a7c4a"/></svg>';

    uploadIcon(anAdmin(), 'icon', UploadedFile::fake()->createWithContent('favicon.svg', $svg));

    $html = (string) $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('/brand/vakproef1/favicon.svg')
        ->toContain('type="image/svg+xml"')
        ->toContain('sizes="any"')
        ->not->toContain($svg);

    $response = $this->get('/brand/vakproef1/favicon.svg')
        ->assertOk()
        ->assertHeader('Content-Type', 'image/svg+xml')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    // Served from this instance's own origin, so the document may not run anything.
    expect((string) $response->headers->get('Content-Security-Policy'))->toContain("default-src 'none'");
});

it('refuses an SVG favicon that carries script, and stores nothing', function (): void {
    $admin = anAdmin();
    $hostile = '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(1)</script></svg>';

    uploadIcon($admin, 'icon', UploadedFile::fake()->createWithContent('favicon.svg', $hostile));

    expect(Storage::disk('public')->allFiles('brand/vakproef1'))->toBe([]);

    $page = (string) $this->actingAs($admin, 'admin')->get('/admin/appearance')->assertOk()->getContent();

    expect($page)->toContain(__('panel.brand.favicon_state_default'));
});

it('refuses an SVG favicon that points at another site, through the panel, and stores nothing', function (): void {
    // PW-15: the file carries no script at all - one <image> whose href is somebody else's
    // server. Served from our origin, that makes every visitor's browser call the uploader's
    // URL, which is a tracking pixel rather than an exploit. The panel is the path an admin
    // really uses, so the refusal is proved here and not only in the pipeline's own test.
    $admin = anAdmin();
    $tracker = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32">'
        .'<image href="https://tracker.example/pixel.png" width="32" height="32"/></svg>';

    Livewire::actingAs($admin, 'admin')
        ->test(AppearanceSettings::class)
        ->set('data.icon', UploadedFile::fake()->createWithContent('favicon.svg', $tracker))
        ->call('save')
        ->assertNotified(__('panel.appearance.invalid'));

    expect(Storage::disk('public')->allFiles('brand/vakproef1'))->toBe([]);

    $page = (string) $this->actingAs($admin, 'admin')->get('/admin/appearance')->assertOk()->getContent();

    expect($page)->toContain(__('panel.brand.favicon_state_default'));
});

it('refuses a favicon above the 12 MB input ceiling, in the field and in the store', function (): void {
    Livewire::actingAs(anAdmin(), 'admin')
        ->test(AppearanceSettings::class)
        ->set('data.icon', UploadedFile::fake()->create('huge.png', 13_000, 'image/png'))
        ->call('save')
        ->assertHasErrors(['data.icon']);

    expect(Storage::disk('public')->allFiles('brand/vakproef1'))->toBe([]);
});

it('names the favicon in Dutch, and renders no raw translation key', function (): void {
    $html = (string) $this->actingAs(anAdmin(), 'admin')->get('/admin/appearance')->assertOk()->getContent();

    $visible = (string) preg_replace(
        ['/<style\b.*?<\/style>/is', '/<script\b.*?<\/script>/is', '/\sstyle="[^"]*"/i'],
        '',
        $html,
    );

    expect($visible)->toContain(__('panel.brand.favicon'))
        ->toContain(__('panel.brand.favicon_help'))
        ->toContain(__('panel.brand.current_favicon'))
        ->toContain(__('panel.brand.remove_favicon'));

    // A key that reaches the page is a missing translation: `panel.brand.favicon` is a
    // name for a translator, never a word for an admin. Only this section's keys are
    // counted - the panel toolbar's own untranslated labels are a different defect, in a
    // different file, and a test here cannot fix them.
    preg_match_all('/\bpanel\.brand\.[a-z0-9_.]+/i', $visible, $keys);

    expect($keys[0])->toBe([]);
});
