<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Theme;

use Vakproef\Shared\Domain\Exception\InvalidTheme;

/**
 * The closed set of design tokens one instance may change.
 *
 * A token set is auditable; a style editor is an XSS hole (ADR-0004). Every value
 * is checked against an allow-list or a strict pattern before it can reach a page,
 * which is what makes rendering the set into :root safe without escaping tricks.
 *
 * Two kinds of token, because two kinds of thing they are:
 *
 * - shared: the brand's own colours and the shape of the page (font stack, radius,
 *   density, logo height, default mode). One value, both modes, unless overridden.
 * - per mode: the four surfaces and the border. Light and dark are two palettes, so
 *   every surface token has two values, and an instance may override either.
 *
 * A brand colour becomes per mode the moment it is overridden for one mode (ADR-0006
 * follow-up: an accent that reads on white does not read on navy). The override lives
 * in `perMode`, never in a column per token per mode.
 *
 * Pure PHP: the shell, the panel, the preview and the tests all read this object, and
 * none of them has to know where the values came from.
 */
final readonly class ThemeTokens
{
    /**
     * The font stacks an instance may choose from, name => the CSS it renders.
     */
    public const FONT_STACKS = [
        'instrument-sans' => "'Instrument Sans', ui-sans-serif, system-ui, sans-serif",
        'system' => 'ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif',
        'serif' => 'Georgia, "Times New Roman", serif',
    ];

    public const DENSITIES = ['compact', 'normal', 'roomy'];

    /**
     * What each density actually does, as CSS lengths: the vertical padding of a row and
     * the space between two sections.
     *
     * A stored value nothing renders is a control that does nothing (the defect this
     * replaces: `density` was saved, validated and drawn, and no stylesheet read it). The
     * numbers live here, next to the allow-list they belong to, so "three settings" is
     * three renderings and a test can hold the two together.
     */
    public const DENSITY_SPACING = [
        'compact' => ['row' => '.4rem', 'section' => '1.25rem'],
        'normal' => ['row' => '.75rem', 'section' => '2rem'],
        'roomy' => ['row' => '1.15rem', 'section' => '3rem'],
    ];

    /**
     * The palettes that exist. Two, and no more: every screen is painted from one of
     * these, which is what makes "works in dark mode" a property of the skin.
     */
    public const MODES = ['light', 'dark'];

    /**
     * What an instance may pick as its default: a palette, or the visitor's operating
     * system. "system" is not a third palette - it is a rule about which of the two
     * to use, and it is the shipped default because that is what a visitor expects.
     */
    public const DEFAULT_MODES = ['light', 'dark', 'system'];

    /**
     * The tokens that always have a value per mode.
     */
    public const SURFACE_TOKENS = ['background', 'surface', 'text', 'muted', 'border'];

    /**
     * The brand colours. Shared by default, per mode once overridden for one mode.
     */
    public const BRAND_COLOURS = ['primary', 'secondary', 'accent', 'success', 'warning', 'danger'];

    public const LOGO_HEIGHT_MIN = 16;

    public const LOGO_HEIGHT_MAX = 96;

    public const LOGO_HEIGHT_DEFAULT = 48;

    /**
     * How round a corner may be, in pixels. Zero is a square instance, not a missing
     * value, so the bound is the shape of the token and not a validation detail: the
     * panel's fields state it, the aggregate enforces it, and neither keeps its own copy.
     */
    public const RADIUS_MIN = 0;

    public const RADIUS_MAX = 32;

    /**
     * The image types a logo may be. No SVG: an SVG is a document that may carry
     * script and external references, so serving an uploaded one is an XSS hole on
     * the instance's own origin. Raster only, re-encoded on the way in (no EXIF).
     */
    public const LOGO_EXTENSIONS = ['png', 'jpg', 'jpeg', 'webp'];

    /**
     * The image types a favicon may be: the raster set a logo may be, plus SVG.
     *
     * SVG is allowed here and nowhere else, and the reason is the shape of the two
     * uploads. A favicon is one square drawn at 32 pixels, where a vector is the only
     * format that stays sharp; it is also served as `image/svg+xml` with a policy that
     * forbids script and subresources, so the document cannot do anything a tab icon
     * has no business doing. A logo sits in a mail header, where an SVG is a security
     * surface nobody needs.
     */
    public const ICON_EXTENSIONS = ['png', 'jpg', 'jpeg', 'webp', 'svg'];

    private const COLOUR = '/^#[0-9a-f]{6}$/';

    /**
     * @param  array<string, array<string, string>>  $perMode  mode => token => #rrggbb
     */
    public function __construct(
        public string $brand,
        public ?string $logo,
        public string $primary,
        public string $secondary,
        public string $accent,
        public string $success,
        public string $warning,
        public string $danger,
        public string $fontStack,
        public int $radius,
        public string $density,
        public string $mode,
        public int $logoHeight = self::LOGO_HEIGHT_DEFAULT,
        public array $perMode = [],
        public ?string $icon = null,
    ) {
        if (trim($this->brand) === '') {
            throw InvalidTheme::because('the brand name cannot be empty.');
        }

        self::assertColour('THEME_PRIMARY', $this->primary);
        self::assertColour('THEME_SECONDARY', $this->secondary);
        self::assertColour('THEME_ACCENT', $this->accent);
        self::assertColour('THEME_SUCCESS', $this->success);
        self::assertColour('THEME_WARNING', $this->warning);
        self::assertColour('THEME_DANGER', $this->danger);

        if ($this->logo !== null) {
            self::assertLogo($this->logo);
        }

        if ($this->icon !== null) {
            self::assertIcon($this->icon);
        }

        if (! array_key_exists($this->fontStack, self::FONT_STACKS)) {
            throw InvalidTheme::because(sprintf('THEME_FONT_STACK must be one of: %s.', implode(', ', array_keys(self::FONT_STACKS))));
        }

        if ($this->radius < self::RADIUS_MIN || $this->radius > self::RADIUS_MAX) {
            throw InvalidTheme::because(sprintf('THEME_RADIUS must be a number of pixels between %d and %d.', self::RADIUS_MIN, self::RADIUS_MAX));
        }

        if ($this->logoHeight < self::LOGO_HEIGHT_MIN || $this->logoHeight > self::LOGO_HEIGHT_MAX) {
            throw InvalidTheme::because(sprintf('THEME_LOGO_HEIGHT must be a number of pixels between %d and %d.', self::LOGO_HEIGHT_MIN, self::LOGO_HEIGHT_MAX));
        }

        if (! in_array($this->density, self::DENSITIES, true)) {
            throw InvalidTheme::because(sprintf('THEME_DENSITY must be one of: %s.', implode(', ', self::DENSITIES)));
        }

        if (! in_array($this->mode, self::DEFAULT_MODES, true)) {
            throw InvalidTheme::because(sprintf('THEME_MODE must be one of: %s.', implode(', ', self::DEFAULT_MODES)));
        }

        foreach ($this->perMode as $mode => $tokens) {
            if (! in_array($mode, self::MODES, true)) {
                throw InvalidTheme::because(sprintf('THEME_PER_MODE has a value for "%s", which is not one of: %s.', $mode, implode(', ', self::MODES)));
            }

            foreach ($tokens as $token => $value) {
                if (! in_array($token, [...self::SURFACE_TOKENS, ...self::BRAND_COLOURS], true)) {
                    throw InvalidTheme::because(sprintf('THEME_PER_MODE_%s names "%s", which is not a token with a per-mode value.', strtoupper($mode), $token));
                }

                self::assertColour(sprintf('THEME_PER_MODE_%s_%s', strtoupper($mode), strtoupper($token)), $value);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public static function fromArray(array $values): self
    {
        $logo = $values['logo'] ?? null;
        $icon = $values['icon'] ?? null;
        $perMode = $values['per_mode'] ?? [];

        if (is_string($perMode)) {
            $decoded = json_decode($perMode, true);
            $perMode = is_array($decoded) ? $decoded : [];
        }

        return new self(
            brand: (string) ($values['brand'] ?? ''),
            logo: is_string($logo) && $logo !== '' ? $logo : null,
            primary: (string) ($values['primary'] ?? ''),
            secondary: (string) ($values['secondary'] ?? ''),
            accent: (string) ($values['accent'] ?? ''),
            success: (string) ($values['success'] ?? ''),
            warning: (string) ($values['warning'] ?? ''),
            danger: (string) ($values['danger'] ?? ''),
            fontStack: (string) ($values['font_stack'] ?? ''),
            radius: (int) ($values['radius'] ?? 0),
            density: (string) ($values['density'] ?? ''),
            mode: (string) ($values['mode'] ?? ''),
            logoHeight: (int) ($values['logo_height'] ?? self::LOGO_HEIGHT_DEFAULT),
            perMode: is_array($perMode) ? self::normalise($perMode) : [],
            icon: is_string($icon) && $icon !== '' ? $icon : null,
        );
    }

    /**
     * The palette this instance's default mode resolves to.
     *
     * "system" is a rule, not a palette: it resolves to light here and the CSS media
     * query in the shell is what makes it follow the visitor's operating system.
     */
    public function paletteMode(): string
    {
        return $this->mode === 'dark' ? 'dark' : 'light';
    }

    /**
     * Whether the visitor's operating system decides the palette when they have not
     * chosen one themselves.
     */
    public function followsSystem(): bool
    {
        return $this->mode === 'system';
    }

    /**
     * One brand colour, in one mode: the override when there is one, the shared value
     * otherwise.
     */
    public function brandColour(string $token, string $mode): string
    {
        return $this->perMode[$mode][$token] ?? match ($token) {
            'primary' => $this->primary,
            'secondary' => $this->secondary,
            'accent' => $this->accent,
            'success' => $this->success,
            'warning' => $this->warning,
            'danger' => $this->danger,
            default => throw new \InvalidArgumentException(sprintf('"%s" is not a brand colour', $token)),
        };
    }

    /**
     * The five surfaces of one mode: the override when there is one, the shipped
     * palette otherwise.
     *
     * @return array<string, string>
     */
    public function surfaces(string $mode): array
    {
        $shipped = Palette::forMode($mode);
        $surfaces = [];

        foreach (self::SURFACE_TOKENS as $token) {
            $surfaces[$token] = $this->perMode[$mode][$token] ?? $shipped[$token];
        }

        return $surfaces;
    }

    /**
     * Whether this token has a value of its own in this mode.
     */
    public function overrides(string $mode, string $token): bool
    {
        return array_key_exists($token, $this->perMode[$mode] ?? []);
    }

    /**
     * The colour of one token in one mode, whatever kind of token it is.
     */
    public function colour(string $token, string $mode): string
    {
        return in_array($token, self::BRAND_COLOURS, true)
            ? $this->brandColour($token, $mode)
            : $this->surfaces($mode)[$token];
    }

    /**
     * Everything that does not differ per mode, rendered once.
     *
     * @return array<string, string>
     */
    public function sharedVariables(): array
    {
        return [
            '--vakproef-font-stack' => self::FONT_STACKS[$this->fontStack],
            '--vakproef-radius' => $this->radius.'px',
            '--vakproef-density' => $this->density,
            '--vakproef-mode' => $this->mode,
            '--vakproef-logo-height' => $this->logoHeight.'px',
            ...$this->densityVariables(),
        ];
    }

    /**
     * The spacing one density renders: a row's vertical padding and the gap between two
     * sections.
     *
     * Two properties rather than one, because "denser" is not a scale factor on this
     * design: a table row tightens by a few pixels while a section keeps breathing.
     *
     * @return array<string, string>
     */
    public function densityVariables(): array
    {
        $spacing = self::DENSITY_SPACING['normal'];

        foreach (self::DENSITY_SPACING as $density => $candidate) {
            if ($density === $this->density) {
                $spacing = $candidate;
            }
        }

        return [
            '--vakproef-density-row' => $spacing['row'],
            '--vakproef-density-section' => $spacing['section'],
        ];
    }

    /**
     * Every custom property one mode renders: the brand colours, the readable colour
     * that goes on top of the primary, and the five surfaces.
     *
     * @return array<string, string>
     */
    public function variablesForMode(string $mode): array
    {
        $variables = [];
        $surfaces = $this->surfaces($mode);
        $primary = $this->brandColour('primary', $mode);

        foreach (self::BRAND_COLOURS as $token) {
            $variables['--vakproef-'.$token] = $this->brandColour($token, $mode);
        }

        // Text on a filled button: whichever of the two shipped extremes reads better
        // on this primary. Computed, not configured - an instance that sets a pale
        // primary gets dark labels without having to know the token exists.
        $variables['--vakproef-on-primary'] = Contrast::ratio('#ffffff', $primary) >= Contrast::ratio('#0b1220', $primary)
            ? '#ffffff'
            : '#0b1220';

        $variables['--vakproef-bg'] = $surfaces['background'];
        $variables['--vakproef-surface'] = $surfaces['surface'];
        $variables['--vakproef-text'] = $surfaces['text'];
        $variables['--vakproef-muted'] = $surfaces['muted'];
        $variables['--vakproef-border'] = $surfaces['border'];

        return $variables;
    }

    /**
     * The custom properties the shell renders, in this instance's default mode.
     *
     * Kept as one call for the callers that render a single palette (the printed
     * certificate, a page with no theme switch); a shell with two modes renders
     * sharedVariables() once and variablesForMode() per mode.
     *
     * @return array<string, string>
     */
    public function cssVariables(): array
    {
        return [...$this->sharedVariables(), ...$this->variablesForMode($this->paletteMode())];
    }

    /**
     * The shipped palette of one mode, as custom properties. No instance values.
     *
     * @return array<string, string>
     */
    public static function paletteVariables(string $mode): array
    {
        $palette = Palette::forMode($mode);

        return [
            '--vakproef-bg' => $palette['background'],
            '--vakproef-surface' => $palette['surface'],
            '--vakproef-text' => $palette['text'],
            '--vakproef-muted' => $palette['muted'],
            '--vakproef-border' => $palette['border'],
        ];
    }

    /**
     * Every pair of colours that does not clear WCAG 2.2 AA in the mode it renders in.
     *
     * A warning, never a refusal: an instance may be wrong on purpose (a house style
     * that is legible in print and not on screen), and a panel that refuses to save
     * would be a bug of its own. The shipped palettes clear both lines, which is
     * asserted in tests/Unit/Shared/Domain/PaletteContrastTest.php.
     *
     * @return list<array{mode: string, pair: string, foreground: string, background: string, ratio: float, minimum: float}>
     */
    public function contrastWarnings(): array
    {
        $warnings = [];

        foreach (self::MODES as $mode) {
            $surfaces = $this->surfaces($mode);

            foreach ([
                ['pair' => 'text on background', 'foreground' => $surfaces['text'], 'background' => $surfaces['background'], 'minimum' => Contrast::BODY],
                ['pair' => 'text on surface', 'foreground' => $surfaces['text'], 'background' => $surfaces['surface'], 'minimum' => Contrast::BODY],
                ['pair' => 'muted on background', 'foreground' => $surfaces['muted'], 'background' => $surfaces['background'], 'minimum' => Contrast::UI],
                ['pair' => 'muted on surface', 'foreground' => $surfaces['muted'], 'background' => $surfaces['surface'], 'minimum' => Contrast::UI],
                ['pair' => 'border on background', 'foreground' => $surfaces['border'], 'background' => $surfaces['background'], 'minimum' => Contrast::UI],
                ['pair' => 'border on surface', 'foreground' => $surfaces['border'], 'background' => $surfaces['surface'], 'minimum' => Contrast::UI],
            ] as $pair) {
                $ratio = Contrast::ratio($pair['foreground'], $pair['background']);

                if (! Contrast::passes($ratio, $pair['minimum'])) {
                    $warnings[] = [
                        'mode' => $mode,
                        'pair' => $pair['pair'],
                        'foreground' => $pair['foreground'],
                        'background' => $pair['background'],
                        'ratio' => round($ratio, 2),
                        'minimum' => $pair['minimum'],
                    ];
                }
            }
        }

        return $warnings;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'brand' => $this->brand,
            'logo' => $this->logo,
            'icon' => $this->icon,
            'primary' => $this->primary,
            'secondary' => $this->secondary,
            'accent' => $this->accent,
            'success' => $this->success,
            'warning' => $this->warning,
            'danger' => $this->danger,
            'font_stack' => $this->fontStack,
            'radius' => $this->radius,
            'density' => $this->density,
            'mode' => $this->mode,
            'logo_height' => $this->logoHeight,
            'per_mode' => self::normalise($this->perMode),
        ];
    }

    public function equals(self $other): bool
    {
        return $this->toArray() === $other->toArray();
    }

    /**
     * A stable shape for the overrides: modes in palette order, tokens in token order,
     * so that two equal sets serialize identically and a save can compare them.
     *
     * @param  array<string, array<string, string>>  $perMode
     * @return array<string, array<string, string>>
     */
    /**
     * Puts the per-mode map in a stable order and lower-cases the colours, and keeps
     * everything it does not recognise.
     *
     * Keeping the unknown entries is deliberate: this method normalises, it does not
     * validate, so a typo in a stored row reaches the constructor and is refused there
     * instead of being dropped here and rendering as "the shipped colour, but nobody
     * knows why".
     *
     * @param  array<mixed>  $perMode
     * @return array<string, mixed>
     */
    private static function normalise(array $perMode): array
    {
        $normalised = [];

        foreach (self::MODES as $mode) {
            if (! isset($perMode[$mode]) || ! is_array($perMode[$mode])) {
                continue;
            }

            $tokens = [];

            foreach ([...self::SURFACE_TOKENS, ...self::BRAND_COLOURS] as $token) {
                $value = $perMode[$mode][$token] ?? null;

                if (is_string($value) && $value !== '') {
                    $tokens[$token] = strtolower($value);
                }
            }

            foreach ($perMode[$mode] as $token => $value) {
                if (! array_key_exists($token, $tokens)) {
                    $tokens[$token] = $value;
                }
            }

            if ($tokens !== []) {
                $normalised[$mode] = $tokens;
            }

            unset($perMode[$mode]);
        }

        foreach ($perMode as $mode => $tokens) {
            $normalised[(string) $mode] = $tokens;
        }

        return $normalised;
    }

    private static function assertColour(string $token, string $value): void
    {
        if (preg_match(self::COLOUR, $value) !== 1) {
            throw InvalidTheme::because(sprintf('%s must be a colour of the form #rrggbb, "%s" given.', $token, $value));
        }
    }

    private static function assertLogo(string $logo): void
    {
        $extension = strtolower(pathinfo($logo, \PATHINFO_EXTENSION));

        if (! in_array($extension, self::LOGO_EXTENSIONS, true)) {
            throw InvalidTheme::because(sprintf('THEME_LOGO must be a .%s file, "%s" given.', implode(', .', self::LOGO_EXTENSIONS), $logo));
        }
    }

    private static function assertIcon(string $icon): void
    {
        $extension = strtolower(pathinfo($icon, \PATHINFO_EXTENSION));

        if (! in_array($extension, self::ICON_EXTENSIONS, true)) {
            throw InvalidTheme::because(sprintf('THEME_ICON must be a .%s file, "%s" given.', implode(', .', self::ICON_EXTENSIONS), $icon));
        }
    }
}
