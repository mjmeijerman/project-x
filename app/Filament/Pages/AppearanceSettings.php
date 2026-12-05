<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Concerns\GuardedByFeature;
use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Vakproef\Shared\Application\Appearance\CurrentAppearance;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Application\Feature\EnabledFeatures;
use Vakproef\Shared\Domain\Event\AppearanceChangeRequested;
use Vakproef\Shared\Domain\Exception\InvalidTheme;
use Vakproef\Shared\Domain\Feature\Feature;
use Vakproef\Shared\Domain\Id;
use Vakproef\Shared\Domain\Instance\Instance;
use Vakproef\Shared\Domain\Theme\ThemeTokens;
use Vakproef\Shared\Infrastructure\Theme\FaviconRenditions;
use Vakproef\Shared\Infrastructure\Theme\InvalidFavicon;
use Vakproef\Shared\Infrastructure\Theme\InvalidLogo;
use Vakproef\Shared\Infrastructure\Theme\LogoRenditions;
use Vakproef\Shared\Infrastructure\Theme\PublicIcon;
use Vakproef\Shared\Infrastructure\Theme\PublicLogo;
use Vakproef\Shared\Infrastructure\Theme\Raster;

/**
 * The appearance of this instance: one page, because the tokens are one closed set.
 *
 * The page is a *draft editor*. Every field is live, and every live update does one
 * thing: re-render the preview from the values currently in the form. Nothing is
 * written, no event is dispatched and no outbox row appears until Save, which is the
 * one place a draft becomes a fact (ADR-0006).
 *
 * Per-mode values are the interesting part. A mode's tab opens showing what that mode
 * renders *now* - the override when there is one, the shared value otherwise - and the
 * rule for storing is "changed since the tab opened is an override, unchanged is
 * inheritance". That is what makes "change the shared primary and dark follows" true
 * without a second switch per colour.
 *
 * @property-read Schema $form
 */
final class AppearanceSettings extends Page
{
    use GuardedByFeature;

    /**
     * The id the panel's `:root` token block carries, so a page that is already open can
     * be handed the block the save produced (see reemit()). The layout renders it; this
     * page is the only thing that changes it.
     */
    public const TOKENS_ELEMENT = 'vakproef-panel-tokens';

    /** @var array<string, mixed> | null */
    public ?array $data = [];

    /**
     * What the form opened with, per mode and per token.
     *
     * The comparison base for "is this an override": a value the admin did not touch is
     * inheritance, and a value they did touch is theirs to keep even when it later
     * matches the shared one again.
     *
     * @var array<string, mixed>
     */
    public array $origin = [];

    protected static ?string $slug = 'appearance';

    public static function shouldRegisterNavigation(): bool
    {
        return app(EnabledFeatures::class)->isEnabled(Feature::Appearance);
    }

    public function mount(): void
    {
        $tokens = $this->current()->tokens();
        $shipped = $this->shipped();

        $this->form->fill($this->formState($tokens));

        // The shipped values are held separately: a reset means "back to what the
        // instance was born with", not "back to what the last admin saved".
        $this->origin = [
            ...$this->formState($tokens),
            'shipped' => [
                'font_stack' => $shipped->fontStack,
                'radius' => $shipped->radius,
                'density' => $shipped->density,
                'logo_height' => $shipped->logoHeight,
                ...array_combine(
                    ThemeTokens::BRAND_COLOURS,
                    array_map(static fn (string $token): string => $shipped->brandColour($token, 'light'), ThemeTokens::BRAND_COLOURS),
                ),
                'modes' => array_combine(
                    ThemeTokens::MODES,
                    array_map(static fn (string $mode): array => [
                        ...$shipped->surfaces($mode),
                        ...array_combine(
                            ThemeTokens::BRAND_COLOURS,
                            array_map(static fn (string $token): string => $shipped->brandColour($token, $mode), ThemeTokens::BRAND_COLOURS),
                        ),
                    ], ThemeTokens::MODES),
                ),
            ],
        ];
    }

    public static function getNavigationLabel(): string
    {
        return __('panel.appearance.navigation');
    }

    public function getTitle(): string
    {
        return __('panel.appearance.title');
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema->statePath('data');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('panel.brand.title'))
                ->schema([
                    TextInput::make('brand')
                        ->label(__('panel.brand.name'))
                        ->required()
                        ->maxLength(80)
                        ->live(onBlur: true),
                    $this->bounded(
                        TextInput::make('logo_height')->label(__('panel.brand.logo_height')),
                        ThemeTokens::LOGO_HEIGHT_MIN,
                        ThemeTokens::LOGO_HEIGHT_MAX,
                        __('panel.brand.logo_height_bounds'),
                        __('panel.brand.logo_height_help'),
                    )->live(onBlur: true),
                    FileUpload::make('logo')
                        ->label(__('panel.brand.logo'))
                        ->helperText(__('panel.brand.logo_help').' '.__('panel.cropper.no_js'))
                        ->disk('local')
                        ->directory('appearance-uploads')
                        ->visibility('private')
                        ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])
                        // The ceiling is on the *input*, not on what is stored: a phone
                        // photograph is what an admin has, and 12 MB is the number the
                        // help text, this field, the Livewire temporary upload and
                        // LogoRenditions all use. The shrinking happens on Save.
                        ->maxSize(Raster::MAX_UPLOAD_KILOBYTES)
                        ->validationMessages(['max' => __('panel.brand.logo_too_large')])
                        ->imageEditor(false)
                        ->columnSpanFull(),
                    // The favicon is a second field, not the logo squeezed: a wordmark
                    // is 4:1 and a tab icon is 1:1, so one upload cannot be both. Square,
                    // and cropped by its own 1:1 frame (favicon-cropper.blade.php) - the
                    // logo cropper draws a 4:1 frame and skips this field by its label.
                    FileUpload::make('icon')
                        ->label(__('panel.brand.favicon'))
                        ->helperText(__('panel.brand.favicon_help'))
                        ->disk('local')
                        ->directory('appearance-uploads')
                        ->visibility('private')
                        ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp', 'image/svg+xml'])
                        // Same input ceiling as the logo, and the refusal repeats it in
                        // the admin's own language. An SVG has its own, smaller ceiling
                        // (Raster::MAX_SVG_BYTES) because it is a document; that one is
                        // decided by FaviconRenditions::store, which knows which of the
                        // two it was handed.
                        ->maxSize(Raster::MAX_UPLOAD_KILOBYTES)
                        ->validationMessages(['max' => __('panel.brand.favicon_too_large')])
                        ->imageEditor(false)
                        ->columnSpanFull(),
                ])
                ->columns(2),

            Section::make(__('panel.colours.title'))
                ->schema([
                    // The shared brand colours are the base every per-mode override is
                    // derived from, so they come first: below the tabs they sat under the
                    // tallest block on the page, and the field an admin reaches for first
                    // was the last one they scrolled to.
                    Section::make(__('panel.colours.shared'))
                        ->description(__('panel.colours.shared_help'))
                        ->schema(array_map(fn (string $token): ColorPicker => $this->sharedColour($token), ThemeTokens::BRAND_COLOURS))
                        ->columns(3),
                    Tabs::make()
                        ->persistTabInQueryString()
                        ->tabs([
                            $this->modeTab('light'),
                            $this->modeTab('dark'),
                        ]),
                ]),

            Section::make(__('panel.shape.title'))
                ->schema([
                    $this->bounded(
                        TextInput::make('radius')->label(__('panel.shape.radius')),
                        ThemeTokens::RADIUS_MIN,
                        ThemeTokens::RADIUS_MAX,
                        __('panel.shape.radius_bounds'),
                    )->live(onBlur: true),
                    Select::make('density')
                        ->label(__('panel.shape.density'))
                        ->helperText(__('panel.shape.density_help'))
                        // The three settings are three spacings the shell and the panel
                        // actually render, so the label names the effect and not the
                        // stored word.
                        ->options([
                            'compact' => __('panel.shape.density_compact'),
                            'normal' => __('panel.shape.density_normal'),
                            'roomy' => __('panel.shape.density_roomy'),
                        ])
                        ->required()
                        ->live(),
                    Select::make('font_stack')
                        ->label(__('panel.shape.font'))
                        // FONT_STACKS maps a name to the CSS it renders; the form chooses
                        // the name, never the CSS.
                        ->options(array_combine(array_keys(ThemeTokens::FONT_STACKS), array_keys(ThemeTokens::FONT_STACKS)))
                        ->required()
                        ->live(),
                    Select::make('mode')
                        ->label(__('panel.shape.mode'))
                        ->helperText(__('panel.shape.mode_help'))
                        ->options([
                            'light' => __('panel.mode.light'),
                            'dark' => __('panel.mode.dark'),
                            'system' => __('panel.mode.system'),
                        ])
                        ->required()
                        ->live(),
                ])
                ->columns(2),

            Section::make(__('panel.brand.current_logo'))
                ->description(__('panel.brand.current_logo_help'))
                ->schema([
                    View::make('filament.logo-cropper')
                        ->viewData(fn (): array => [
                            // The cropper paints the frame an out-zoomed logo sits on and the
                            // renditions beside it with the draft tokens, so what it shows is
                            // what saving would produce.
                            'tokens' => $this->draft(),
                            'mode' => $this->defaultMode(),
                        ]),
                    View::make('filament.current-logo')
                        ->viewData(fn (): array => [
                            'url' => app(PublicLogo::class)->url($this->current()->tokens()->logo),
                            'label' => __('panel.brand.remove_logo'),
                            'cropLabel' => __('panel.cropper.current'),
                        ]),
                    Actions::make([
                        Action::make('removeLogo')
                            ->label(__('panel.brand.remove_logo'))
                            ->color('danger')
                            ->requiresConfirmation()
                            ->action('removeLogo'),
                    ]),
                ]),

            // The favicon's own block: its own previews, its own sentence about which of
            // the three states is in force, and its own remove action.
            Section::make(__('panel.brand.current_favicon'))
                ->description(__('panel.brand.current_favicon_help'))
                ->schema([
                    View::make('filament.favicon-cropper')
                        ->viewData(fn (): array => [
                            // Same draft tokens as the logo cropper: the square an
                            // out-zoomed mark sits on is the site's own background, and
                            // an admin should see that colour before saving, not after.
                            'tokens' => $this->draft(),
                            'mode' => $this->defaultMode(),
                        ]),
                    View::make('filament.current-icon')
                        ->viewData(fn (): array => [
                            'previews' => app(PublicIcon::class)->previews($this->current()->tokens()->icon, $this->current()->tokens()->logo),
                            'state' => app(PublicIcon::class)->state($this->current()->tokens()->icon, $this->current()->tokens()->logo),
                            'cropLabel' => __('panel.favicon_cropper.current'),
                        ]),
                    Actions::make([
                        Action::make('removeIcon')
                            ->label(__('panel.brand.remove_favicon'))
                            ->color('danger')
                            ->requiresConfirmation()
                            ->action('removeIcon'),
                    ]),
                ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                // A number input with a min and a max is validated by the browser before
                // the request is even built, and its bubble says "Value must be less than
                // or equal to 32": a second sentence about a bound this page words
                // itself, in a language nobody here chose. min and max still stop the
                // stepper; what steps aside is the browser's own refusal, so the refusal
                // the admin reads is the one the field already showed.
                ->extraAttributes(['novalidate' => true])
                ->footer([
                    Actions::make([
                        Action::make('save')
                            ->label(__('panel.appearance.save'))
                            ->submit('save')
                            ->keyBindings(['mod+s']),
                    ]),
                ]),
        ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();
        $instance = app(Instance::class);

        // The mode the page was served with, before this save: the reemit below needs both
        // ends to know whether the browser's own choice is still "nobody chose yet".
        $previousMode = $this->current()->tokens()->mode;

        try {
            $tokens = ThemeTokens::fromArray($this->tokenInput());
        } catch (InvalidTheme $error) {
            $this->refuse($error->getMessage());

            return;
        }

        $logo = $state['logo'] ?? null;
        $icon = $state['icon'] ?? null;

        // The favicon first, and deliberately: its own store refuses before it writes
        // anything (size, then type, then an SVG that carries script), so a refused
        // favicon never leaves a new logo behind under the old row's file names.
        if (is_string($icon) && $icon !== '') {
            // Not a refusal, a notice: the spec's rule is that a non-square file is
            // contained on the brand colour, and an admin who is told so before the tab
            // shows a small band knows why it looks like that.
            $square = app(FaviconRenditions::class)->isSquare($icon);

            try {
                $tokens = ThemeTokens::fromArray([
                    ...$tokens->toArray(),
                    'icon' => app(FaviconRenditions::class)->store($icon, $instance->slug, $tokens->brandColour('primary', 'light')),
                ]);
            } catch (InvalidFavicon $error) {
                $this->refuse($error->sentence());

                return;
            }

            if (! $square) {
                Notification::make()
                    ->title(__('panel.brand.favicon_not_square'))
                    ->warning()
                    ->send();
            }
        }

        if (is_string($logo) && $logo !== '') {
            try {
                $tokens = ThemeTokens::fromArray([
                    ...$tokens->toArray(),
                    // The square renditions are painted in the brand colour, so the stored
                    // icons match the skin the instance saved rather than a guess.
                    'logo' => app(LogoRenditions::class)->store($logo, $instance->slug, $tokens->brandColour('primary', 'light')),
                ]);
            } catch (InvalidLogo $error) {
                $this->refuse($error->sentence());

                return;
            }
        }

        $this->dispatchAppearance($instance, $tokens, $previousMode);

        // Re-fill from what was saved, and take a new comparison base: the values on
        // screen are now the origin, so a second Save of an untouched form changes
        // nothing and records nothing.
        $this->form->fill([...$this->formState($tokens), 'logo' => null, 'icon' => null]);
        $this->origin = [...$this->formState($tokens), 'shipped' => $this->origin['shipped'] ?? []];

        Notification::make()->title(__('panel.appearance.saved'))->success()->send();
    }

    public function removeLogo(): void
    {
        $instance = app(Instance::class);

        app(LogoRenditions::class)->forget($instance->slug);
        $this->dispatchAppearance($instance, ThemeTokens::fromArray([
            ...$this->current()->tokens()->toArray(),
            'logo' => null,
        ]));

        Notification::make()->title(__('panel.brand.logo_removed'))->success()->send();
    }

    /**
     * "Favicon verwijderen": the icon files go, the row forgets them, and the tab falls
     * back to the logo's contained square - never to a blank tab.
     *
     * The logo's `icon-*` renditions are left alone by FaviconRenditions::forget on
     * purpose: they are what this fallback draws.
     */
    public function removeIcon(): void
    {
        $instance = app(Instance::class);

        app(FaviconRenditions::class)->forget($instance->slug);
        $this->dispatchAppearance($instance, ThemeTokens::fromArray([
            ...$this->current()->tokens()->toArray(),
            'icon' => null,
        ]));

        Notification::make()->title(__('panel.brand.favicon_removed'))->success()->send();
    }

    /**
     * One token back to the value the instance shipped with, in the draft only.
     */
    public function resetToken(string $mode, string $token): void
    {
        $shipped = $this->shippedValue($mode, $token);

        if ($shipped === null) {
            return;
        }

        $this->data[$mode][$token] = $shipped;
    }

    /**
     * A whole mode back to the shipped palette, in the draft only: the admin still has
     * to press Save, so a reset is an ordinary appearance change and lands in the
     * outbox like any other.
     */
    public function resetMode(string $mode): void
    {
        foreach ([...ThemeTokens::SURFACE_TOKENS, ...ThemeTokens::BRAND_COLOURS] as $token) {
            $shipped = $this->shippedValue($mode, $token);

            if ($shipped !== null) {
                $this->data[$mode][$token] = $shipped;
            }
        }
    }

    /**
     * "Gedeelde merkkleur": this mode stops overriding one brand colour.
     *
     * The field is set back to the shared value *and* to the comparison base, because
     * inheritance is "unchanged since the tab opened": showing the shared colour while
     * still recording an override of it would be the same lie in the other direction.
     */
    public function clearOverride(string $mode, string $token): void
    {
        if (! in_array($mode, ThemeTokens::MODES, true) || ! in_array($token, ThemeTokens::BRAND_COLOURS, true)) {
            return;
        }

        $shared = $this->current()->tokens()->brandColour($token, 'light');
        $this->data[$mode][$token] = $shared;
        $this->origin[$mode][$token] = $shared;
    }

    /**
     * "Gelijk aan licht": copy the light value into the dark draft, which is the only
     * way a per-mode override means "the same as the other mode".
     */
    public function copyFromLight(string $token): void
    {
        $value = $this->data['light'][$token] ?? null;

        if (is_string($value) && $value !== '') {
            $this->data['dark'][$token] = $value;
        }
    }

    /**
     * The draft as tokens, for the preview and for the contrast warnings.
     *
     * A half-typed value must never break the page: the preview falls back to the saved
     * tokens, so an admin watching the preview while typing "#12" sees the old colours
     * rather than an exception.
     */
    public function draft(): ThemeTokens
    {
        try {
            return ThemeTokens::fromArray($this->tokenInput());
        } catch (\Throwable) {
            return $this->current()->tokens();
        }
    }

    public function previewMode(string $mode): string
    {
        return $mode === 'dark' ? 'dark' : 'light';
    }

    /**
     * The mode a page renders by default: the admin's choice, with "system" resolved the
     * way the shell resolves it for a visitor who has not chosen, which is light.
     */
    public function defaultMode(): string
    {
        return ($this->data['mode'] ?? 'system') === 'dark' ? 'dark' : 'light';
    }

    protected static function feature(): Feature
    {
        return Feature::Appearance;
    }

    /**
     * One mode's tab: its five surfaces, the brand colours it may *override*, and the
     * specimen of that mode, so an admin editing dark sees dark.
     *
     * The shared brand colours are rendered once, in the colours section directly above
     * these tabs, and never here - the page used to draw the same six fields twice, which
     * read as "why are these here again" and left two fields bound to one key. What a tab
     * holds is an override, and it says so in its title and in its helper text.
     */
    private function modeTab(string $mode): Tab
    {
        return Tab::make(__('panel.mode.'.$mode))
            ->schema([
                Section::make(__('panel.colours.surfaces'))
                    ->schema(array_map(fn (string $token): ColorPicker => $this->colour($mode, $token), ThemeTokens::SURFACE_TOKENS))
                    ->columns(3),
                Section::make(__('panel.colours.override'))
                    ->description(__('panel.colours.override_help'))
                    ->schema(array_map(fn (string $token): ColorPicker => $this->override($mode, $token), ThemeTokens::BRAND_COLOURS))
                    ->columns(3),
                Actions::make([
                    Action::make('reset-'.$mode)
                        ->label(__('panel.colours.reset_mode'))
                        ->icon('heroicon-m-arrow-uturn-left')
                        ->action(fn () => $this->resetMode($mode)),
                ]),
                Section::make(__('panel.specimen.title', ['mode' => __('panel.mode.'.$mode)]))
                    ->description(__('panel.appearance.preview_help'))
                    ->schema([
                        // Two frames, not a block of markup: the preview is the shell's own
                        // document, embedded at the widths a learner actually has. What an
                        // admin approves is therefore the page, not a page re-styled by the
                        // panel's CSS and measured against the admin's window.
                        View::make('filament.appearance-frames')
                            ->viewData(fn (): array => [
                                'tokens' => $this->draft(),
                                'mode' => $this->previewMode($mode),
                                'label' => __('panel.mode.'.$mode),
                                'logoUrl' => app(PublicLogo::class)->url($this->current()->tokens()->logo),
                            ]),
                    ]),
                View::make('filament.appearance-contrast')
                    ->viewData(fn (): array => [
                        'mode' => $this->previewMode($mode),
                        'warnings' => $this->draft()->contrastWarnings(),
                    ]),
            ]);
    }

    /**
     * One shared brand colour: the value both modes use unless one of them overrides it.
     *
     * The label is the token's translated name and the helper says where it shows up: the
     * field used to be labelled with the raw custom property (`--vakproef-primary`), which
     * is a CSS name, not a word a person reads.
     */
    private function sharedColour(string $token): ColorPicker
    {
        return ColorPicker::make($token)
            ->label(__('panel.colour.'.$token))
            ->helperText(__('panel.colour.'.$token.'_where'))
            ->format('hex')
            ->required()
            ->rules(['regex:/^#[0-9a-f]{6}$/'])
            ->live(onBlur: true)
            ->suffixAction(
                Action::make('reset')
                    ->icon('heroicon-m-arrow-uturn-left')
                    ->tooltip(__('panel.colours.reset'))
                    ->action(function () use ($token): void {
                        $shipped = $this->shippedValue('light', $token);

                        if ($shipped !== null) {
                            $this->data[$token] = $shipped;
                        }
                    }),
            );
    }

    /**
     * One colour field of one mode. Typing stays possible - a hex value pasted from a
     * brand guide is the normal path - and the picker writes the same validated form.
     */
    private function colour(string $mode, string $token): ColorPicker
    {
        return ColorPicker::make($mode.'.'.$token)
            ->label(__('panel.colour.'.$token))
            ->helperText(__('panel.colour.'.$token.'_where'))
            ->format('hex')
            ->required()
            ->rules(['regex:/^#[0-9a-f]{6}$/'])
            ->live(onBlur: true)
            ->suffixAction(
                Action::make('reset')
                    ->icon('heroicon-m-arrow-uturn-left')
                    ->tooltip(__('panel.colours.reset'))
                    ->action(fn () => $this->resetToken($mode, $token)),
            );
    }

    /**
     * One brand colour as this mode may override it.
     *
     * It opens on the value this mode renders *now* - the override when there is one, the
     * shared colour otherwise - and the rule is the one the page has always used: changed
     * since the tab opened is an override, unchanged is inheritance. The reset action
     * makes it inheritance again without guessing which value that is.
     */
    private function override(string $mode, string $token): ColorPicker
    {
        $field = ColorPicker::make($mode.'.'.$token)
            ->label(__('panel.colour.'.$token))
            ->helperText(__('panel.colours.override_field'))
            ->format('hex')
            ->required()
            ->rules(['regex:/^#[0-9a-f]{6}$/'])
            ->live(onBlur: true)
            ->suffixAction(
                Action::make('sameAsShared')
                    ->icon('heroicon-m-arrow-uturn-left')
                    ->tooltip(__('panel.colours.same_as_shared'))
                    ->action(fn () => $this->clearOverride($mode, $token)),
            );

        // Only dark can copy from light; offering it on light would be a no-op button.
        if ($mode === 'dark') {
            $field->prefixAction(
                Action::make('copyFromLight')
                    ->icon('heroicon-m-clipboard')
                    ->tooltip(__('panel.colours.copy_from_light'))
                    ->action(fn () => $this->copyFromLight($token)),
            );
        }

        return $field;
    }

    /**
     * The form's opening state: the shared brand colours once, and per mode what that
     * mode renders now.
     *
     * @return array<string, mixed>
     */
    private function formState(ThemeTokens $tokens): array
    {
        $state = [
            'brand' => $tokens->brand,
            'logo' => null,
            'icon' => null,
            'logo_height' => $tokens->logoHeight,
            'radius' => $tokens->radius,
            'density' => $tokens->density,
            'font_stack' => $tokens->fontStack,
            'mode' => $tokens->mode,
        ];

        // The shared brand colours sit at the top level of the state, next to the brand
        // and the shape: they are one value for the instance, not one per mode. Only the
        // mode tabs (data.light.*, data.dark.*) are nested, so a saved value's path is
        // predictable from the page.
        foreach (ThemeTokens::BRAND_COLOURS as $token) {
            $state[$token] = $tokens->brandColour($token, 'light');
        }

        foreach (ThemeTokens::MODES as $mode) {
            $surfaces = $tokens->surfaces($mode);
            $state[$mode] = [];

            foreach (ThemeTokens::SURFACE_TOKENS as $token) {
                $state[$mode][$token] = $surfaces[$token];
            }

            foreach (ThemeTokens::BRAND_COLOURS as $token) {
                $state[$mode][$token] = $tokens->brandColour($token, $mode);
            }
        }

        return $state;
    }

    /**
     * What Save writes: the shared brand colours, the five surfaces of both modes, and a
     * brand colour per mode only when the admin changed it in that mode's tab.
     *
     * @return array<string, mixed>
     */
    private function tokenInput(): array
    {
        $current = $this->current()->tokens();
        $perMode = [];

        foreach (ThemeTokens::MODES as $mode) {
            $group = is_array($this->data[$mode] ?? null) ? $this->data[$mode] : [];
            $opened = is_array($this->origin[$mode] ?? null) ? $this->origin[$mode] : [];
            $perMode[$mode] = [];

            foreach (ThemeTokens::SURFACE_TOKENS as $token) {
                $value = $group[$token] ?? $opened[$token] ?? null;

                if (is_string($value) && $value !== '') {
                    $perMode[$mode][$token] = $value;
                }
            }

            foreach (ThemeTokens::BRAND_COLOURS as $token) {
                $value = $group[$token] ?? null;

                // Unchanged since the tab opened means inheritance, and changing
                // nothing has to keep meaning "follow the shared value" - otherwise a
                // shared primary would stop reaching dark mode after one save.
                if (is_string($value) && $value !== '' && $value !== ($opened[$token] ?? null)) {
                    $perMode[$mode][$token] = $value;
                }
            }
        }

        $input = [
            'brand' => (string) ($this->data['brand'] ?? $current->brand),
            'logo' => $current->logo,
            'icon' => $current->icon,
            'font_stack' => (string) ($this->data['font_stack'] ?? $current->fontStack),
            'radius' => (int) ($this->data['radius'] ?? $current->radius),
            'density' => (string) ($this->data['density'] ?? $current->density),
            'mode' => (string) ($this->data['mode'] ?? $current->mode),
            'logo_height' => (int) ($this->data['logo_height'] ?? $current->logoHeight),
            'per_mode' => $perMode,
        ];

        foreach (ThemeTokens::BRAND_COLOURS as $token) {
            $input[$token] = (string) ($this->data[$token] ?? $current->brandColour($token, 'light'));
        }

        return $input;
    }

    private function shippedValue(string $mode, string $token): ?string
    {
        $shipped = $this->origin['shipped']['modes'][$mode] ?? null;

        return is_array($shipped) && is_string($shipped[$token] ?? null) ? $shipped[$token] : null;
    }

    /**
     * A numeric token field that says its bounds before it refuses them.
     *
     * The operator report: "bij Afronding is niet duidelijk dat het max 32 mag zijn
     * zonder dat je op opslaan klikt". Three answers to that one question, from one
     * source - the domain, never this form: the hint under the label, the field's own
     * min and max so a stepper cannot go past them, and the refusal, which repeats the
     * hint's sentence instead of Laravel's generic "must be at least".
     */
    private function bounded(TextInput $field, int $min, int $max, string $sentence, ?string $aside = null): TextInput
    {
        return $field
            ->numeric()
            ->required()
            ->extraInputAttributes(['min' => $min, 'max' => $max, 'step' => 1])
            ->minValue($min)
            ->maxValue($max)
            ->helperText($aside === null ? $sentence : $sentence.' '.$aside)
            ->validationMessages([
                'min' => $sentence,
                'max' => $sentence,
            ]);
    }

    /**
     * One intent event, and the rest of the chain is the application's job: a listener
     * turns it into ApplyAppearance, the aggregate records AppearanceChanged and the
     * shared outbox keeps the fact. The page never writes the row itself, which is what
     * keeps a panel action from being a second write path.
     *
     * The second job is the page in front of the admin: the tokens are re-sent, because
     * the request that saved them is the request that has to show them.
     *
     * @throws InvalidTheme
     */
    private function dispatchAppearance(Instance $instance, ThemeTokens $tokens, ?string $previousMode = null): void
    {
        app(EventDispatcher::class)->dispatch(
            new AppearanceChangeRequested(Id::generate(), new \DateTimeImmutable, $instance->slug, $tokens),
        );

        $this->reemit($tokens, $previousMode);
    }

    /**
     * Hands the page it is already showing the appearance it just saved.
     *
     * A Livewire action re-renders the component, never the layout, so everything the layout
     * emitted was frozen at the values the page was first served with: the `:root` block in
     * the head (and with it the panel's whole colour scale), the tab icon, the panel's brand
     * mark and its name: "als je weergave aanpast moet het na een druk op de knop aangepast
     * zijn zonder dat je handmatig moet refreshen".
     *
     * Each fragment is rendered by *the same view the layout renders* - one renderer, so a
     * second one cannot drift - and the script swaps them by what they are, not by where they
     * were.
     *
     * The mode needs the value the page opened with: the panel's mode is Filament's own, kept
     * per browser in `localStorage`, so the save follows the instance only where nobody has
     * chosen yet. An admin who picked dark on a light instance keeps dark.
     *
     * @throws InvalidTheme
     */
    private function reemit(ThemeTokens $tokens, ?string $previousMode = null): void
    {
        $block = trim(view('components.theme-tokens', [
            'tokens' => $tokens,
            'media' => false,
            'id' => self::TOKENS_ELEMENT,
            'filament' => true,
        ])->render());

        // The same list every page in the instance links, from the values just saved.
        $icons = trim(view('components.shell.icons', [
            'links' => app(PublicIcon::class)->links($tokens->icon, $tokens->logo),
        ])->render());

        $logo = app(PublicLogo::class)->url($tokens->logo);
        $brand = json_encode($tokens->brand, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        $json = static fn (string $value): string => json_encode($value, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

        $script = '(function () { '
            .'var block = document.getElementById('.json_encode(self::TOKENS_ELEMENT, JSON_THROW_ON_ERROR).'); '
            .'if (block) { block.outerHTML = '.json_encode($block, JSON_THROW_ON_ERROR | JSON_HEX_TAG).'; } '
            // The tab icon: the old links go, the saved list arrives. Removing and adding is
            // what makes a state change (no favicon to three renditions) work at all.
            .'Array.prototype.forEach.call(document.querySelectorAll(\'link[rel="icon"], link[rel="apple-touch-icon"]\'), function (link) { link.remove(); }); '
            .'document.head.insertAdjacentHTML(\'beforeend\', '.json_encode($icons, JSON_THROW_ON_ERROR | JSON_HEX_TAG).'); '
            .'Array.prototype.forEach.call(document.querySelectorAll(\'[data-panel-brand]\'), function (name) { name.textContent = '.$brand.'; name.title = '.$brand.'; }); '
            // The same brand, in the two shapes Filament draws it: an image when the instance
            // has a logo, and the name itself when it has none.
            .'Array.prototype.forEach.call(document.querySelectorAll(\'.fi-logo\'), function (mark) { '
            .'if (mark.tagName === \'IMG\') { '.($logo === null ? '' : 'mark.src = '.$json($logo).'; mark.alt = '.$brand.'; ').'return; } '
            .'mark.textContent = '.$brand.'; }); '
            .$this->modeScript($tokens->mode, $previousMode)
            .'})()';

        $this->js($script);
    }

    /**
     * The part of the swap that is Filament's own: its mode lives in `localStorage` per
     * browser and is applied as the `dark` class on `<html>`, which the token block answers.
     *
     * Nothing is emitted unless the saved mode is a different one, because a save of a
     * colour must not overrule the admin's own light/dark switch. When it is different, the
     * browser's stored choice follows it only if it was the instance's old mode or unset,
     * which is exactly "nobody has chosen yet".
     */
    private function modeScript(string $mode, ?string $previousMode): string
    {
        if ($previousMode === null || $previousMode === $mode) {
            return '';
        }

        $modes = json_encode(['previous' => $previousMode, 'mode' => $mode], JSON_THROW_ON_ERROR);

        return 'var modes = '.$modes.'; '
            .'var stored = window.localStorage.getItem(\'filament:theme:mode\'); '
            .'if (stored === null || stored === modes.previous) { window.localStorage.setItem(\'filament:theme:mode\', modes.mode); stored = modes.mode; } '
            .'var dark = stored === \'dark\' || (stored === \'system\' && window.matchMedia(\'(prefers-color-scheme: dark)\').matches); '
            .'document.documentElement.classList.toggle(\'dark\', dark); ';
    }

    private function refuse(string $reason): void
    {
        Notification::make()->title(__('panel.appearance.invalid'))->body($reason)->danger()->send();
    }

    private function current(): CurrentAppearance
    {
        return app(CurrentAppearance::class);
    }

    private function shipped(): ThemeTokens
    {
        return app(ThemeTokens::class);
    }
}
