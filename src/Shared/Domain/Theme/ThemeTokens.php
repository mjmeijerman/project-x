<?php

declare(strict_types=1);

namespace Credentia\Shared\Domain\Theme;

use Credentia\Shared\Domain\Exception\InvalidTheme;

/**
 * The closed set of design tokens one instance may change.
 *
 * A token set is auditable; a style editor is an XSS hole (ADR-0004). Every value
 * is checked against an allow-list or a strict pattern before it can reach a page,
 * which is what makes rendering the set into :root safe without escaping tricks.
 *
 * Pure PHP: the shell, the panel and the tests all read this object, and none of
 * them has to know where the values came from.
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

    public const MODES = ['light', 'dark'];

    /**
     * The image types a logo may be. No SVG: an SVG is a document that may carry
     * script and external references, so serving an uploaded one is an XSS hole on
     * the instance's own origin. Raster only, re-encoded on the way in (no EXIF).
     */
    public const LOGO_EXTENSIONS = ['png', 'jpg', 'jpeg', 'webp'];

    private const COLOUR = '/^#[0-9a-f]{6}$/';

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

        if (! array_key_exists($this->fontStack, self::FONT_STACKS)) {
            throw InvalidTheme::because(sprintf('THEME_FONT_STACK must be one of: %s.', implode(', ', array_keys(self::FONT_STACKS))));
        }

        if ($this->radius < 0 || $this->radius > 32) {
            throw InvalidTheme::because('THEME_RADIUS must be a number of pixels between 0 and 32.');
        }

        if (! in_array($this->density, self::DENSITIES, true)) {
            throw InvalidTheme::because(sprintf('THEME_DENSITY must be one of: %s.', implode(', ', self::DENSITIES)));
        }

        if (! in_array($this->mode, self::MODES, true)) {
            throw InvalidTheme::because(sprintf('THEME_MODE must be one of: %s.', implode(', ', self::MODES)));
        }
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public static function fromArray(array $values): self
    {
        $logo = $values['logo'] ?? null;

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
        );
    }

    /**
     * The custom properties the shell renders, and the only names a stylesheet may use.
     *
     * @return array<string, string>
     */
    public function cssVariables(): array
    {
        return [
            '--credentia-primary' => $this->primary,
            '--credentia-secondary' => $this->secondary,
            '--credentia-accent' => $this->accent,
            '--credentia-success' => $this->success,
            '--credentia-warning' => $this->warning,
            '--credentia-danger' => $this->danger,
            '--credentia-font-stack' => self::FONT_STACKS[$this->fontStack],
            '--credentia-radius' => $this->radius.'px',
            '--credentia-density' => $this->density,
            '--credentia-mode' => $this->mode,
        ];
    }

    /**
     * The palette of one mode, as the custom properties both shells read.
     *
     * The brand tokens (cssVariables) are the instance's; these are the light and
     * dark surfaces every instance shares, which is what makes "works in dark mode"
     * a property of the skin instead of a property of each page.
     *
     * @return array<string, string>
     */
    public static function paletteVariables(string $mode): array
    {
        $palette = Palette::forMode($mode);

        return [
            '--credentia-bg' => $palette['background'],
            '--credentia-surface' => $palette['surface'],
            '--credentia-text' => $palette['text'],
            '--credentia-muted' => $palette['muted'],
            '--credentia-border' => $palette['border'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'brand' => $this->brand,
            'logo' => $this->logo,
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
        ];
    }

    public function equals(self $other): bool
    {
        return $this->toArray() === $other->toArray();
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
}
