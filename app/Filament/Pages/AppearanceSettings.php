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
use Vakproef\Shared\Infrastructure\Theme\InvalidLogo;
use Vakproef\Shared\Infrastructure\Theme\LogoRenditions;
use Vakproef\Shared\Infrastructure\Theme\PublicLogo;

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
                    TextInput::make('logo_height')
                        ->label(__('panel.brand.logo_height'))
                        ->helperText(__('panel.brand.logo_height_help'))
                        ->numeric()
                        ->required()
                        ->minValue(ThemeTokens::LOGO_HEIGHT_MIN)
                        ->maxValue(ThemeTokens::LOGO_HEIGHT_MAX)
                        ->live(onBlur: true),
                    FileUpload::make('logo')
                        ->label(__('panel.brand.logo'))
                        ->helperText(__('panel.brand.logo_help').' '.__('panel.cropper.no_js'))
                        ->disk('local')
                        ->directory('appearance-uploads')
                        ->visibility('private')
                        ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])
                        ->maxSize(4096)
                        ->imageEditor(false)
                        ->columnSpanFull(),
                ])
                ->columns(2),

            Section::make(__('panel.colours.title'))
                ->schema([
                    Tabs::make()
                        ->persistTabInQueryString()
                        ->tabs([
                            $this->modeTab('light'),
                            $this->modeTab('dark'),
                        ]),
                ]),

            Section::make(__('panel.colours.shared'))
                ->description(__('panel.colours.shared_help'))
                ->schema(array_map(fn (string $token): ColorPicker => $this->sharedColour($token), ThemeTokens::BRAND_COLOURS))
                ->columns(3),

            Section::make(__('panel.shape.title'))
                ->schema([
                    TextInput::make('radius')
                        ->label(__('panel.shape.radius'))
                        ->numeric()
                        ->required()
                        ->minValue(0)
                        ->maxValue(32)
                        ->live(onBlur: true),
                    Select::make('density')
                        ->label(__('panel.shape.density'))
                        ->options(array_combine(ThemeTokens::DENSITIES, ThemeTokens::DENSITIES))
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
                    View::make('filament.logo-cropper'),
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
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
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

        try {
            $tokens = ThemeTokens::fromArray($this->tokenInput());
        } catch (InvalidTheme $error) {
            $this->refuse($error->getMessage());

            return;
        }

        $logo = $state['logo'] ?? null;

        if (is_string($logo) && $logo !== '') {
            try {
                $tokens = ThemeTokens::fromArray([
                    ...$tokens->toArray(),
                    'logo' => app(LogoRenditions::class)->store($logo, $instance->slug),
                ]);
            } catch (InvalidLogo $error) {
                $this->refuse($error->getMessage());

                return;
            }
        }

        $this->dispatchAppearance($instance, $tokens);

        // Re-fill from what was saved, and take a new comparison base: the values on
        // screen are now the origin, so a second Save of an untouched form changes
        // nothing and records nothing.
        $this->form->fill([...$this->formState($tokens), 'logo' => null]);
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

    protected static function feature(): Feature
    {
        return Feature::Appearance;
    }

    /**
     * One mode's tab: its five surfaces, its six brand colours and the preview of that
     * mode, so an admin editing dark sees dark.
     */
    private function modeTab(string $mode): Tab
    {
        return Tab::make(__('panel.mode.'.$mode))
            ->schema([
                Section::make(__('panel.colours.surfaces'))
                    ->schema(array_map(fn (string $token): ColorPicker => $this->colour($mode, $token), ThemeTokens::SURFACE_TOKENS))
                    ->columns(3),
                Section::make(__('panel.colours.shared'))
                    ->description(__('panel.colours.per_mode'))
                    ->schema(array_map(fn (string $token): ColorPicker => $this->colour($mode, $token), ThemeTokens::BRAND_COLOURS))
                    ->columns(3),
                Actions::make([
                    Action::make('reset-'.$mode)
                        ->label(__('panel.colours.reset_mode'))
                        ->icon('heroicon-m-arrow-uturn-left')
                        ->action(fn () => $this->resetMode($mode)),
                ]),
                Section::make(__('panel.appearance.preview'))
                    ->description(__('panel.appearance.preview_help'))
                    ->schema([
                        View::make('filament.appearance-preview')
                            ->viewData(fn (): array => [
                                'tokens' => $this->draft(),
                                'mode' => $this->previewMode($mode),
                                'label' => __('panel.mode.'.$mode),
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
     */
    private function sharedColour(string $token): ColorPicker
    {
        return ColorPicker::make($token)
            ->label($token)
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
        $field = ColorPicker::make($mode.'.'.$token)
            ->label($token)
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

        // Only dark can copy from light; offering it on light would be a no-op button.
        if ($mode === 'dark') {
            $field->prefixAction(
                Action::make('sameAsLight')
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
     * One intent event, and the rest of the chain is the application's job: a listener
     * turns it into ApplyAppearance, the aggregate records AppearanceChanged and the
     * shared outbox keeps the fact. The page never writes the row itself, which is what
     * keeps a panel action from being a second write path.
     *
     * @throws InvalidTheme
     */
    private function dispatchAppearance(Instance $instance, ThemeTokens $tokens): void
    {
        app(EventDispatcher::class)->dispatch(
            new AppearanceChangeRequested(Id::generate(), new \DateTimeImmutable, $instance->slug, $tokens),
        );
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
