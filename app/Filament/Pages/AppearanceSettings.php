<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use Credentia\Shared\Application\Appearance\CurrentAppearance;
use Credentia\Shared\Application\EventDispatcher;
use Credentia\Shared\Domain\Event\AppearanceChangeRequested;
use Credentia\Shared\Domain\Exception\InvalidTheme;
use Credentia\Shared\Domain\Id;
use Credentia\Shared\Domain\Instance\Instance;
use Credentia\Shared\Domain\Theme\ThemeTokens;
use Credentia\Shared\Infrastructure\Theme\InvalidLogo;
use Credentia\Shared\Infrastructure\Theme\LogoRenditions;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * The appearance of this instance: one page, because the tokens are one closed set.
 *
 * @property-read Schema $form
 */
final class AppearanceSettings extends Page
{
    /** @var array<string, mixed> | null */
    public ?array $data = [];

    protected static ?string $slug = 'appearance';

    protected static ?string $navigationLabel = 'Weergave';

    public function mount(): void
    {
        $tokens = $this->current()->tokens();

        // The logo is filled empty on purpose: the file input carries a *new* upload, and
        // the logo this instance already has is shown next to it with its own delete
        // action. Filling it with the rendition path would make Save re-read a public
        // file as if an admin had just uploaded it.
        $this->form->fill([
            'brand' => $tokens->brand,
            'primary' => $tokens->primary,
            'secondary' => $tokens->secondary,
            'accent' => $tokens->accent,
            'success' => $tokens->success,
            'warning' => $tokens->warning,
            'danger' => $tokens->danger,
            'radius' => $tokens->radius,
            'density' => $tokens->density,
            'font_stack' => $tokens->fontStack,
            'mode' => $tokens->mode,
        ]);
    }

    public function getTitle(): string
    {
        return 'Weergave';
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema->statePath('data');
    }

    public function form(Schema $schema): Schema
    {
        // Every colour is validated with the same grammar the value object enforces, and
        // the whole set is validated again by ThemeTokens before anything is stored: the
        // form is the first gate, not the only one.
        $colour = static fn (string $name): TextInput => TextInput::make($name)
            ->label($name)
            ->required()
            ->maxLength(7)
            ->rules(['regex:/^#[0-9a-f]{6}$/'])
            ->placeholder('#rrggbb');

        return $schema->components([
            Section::make('Merk')
                ->schema([
                    TextInput::make('brand')->label('Naam')->required()->maxLength(80),
                    FileUpload::make('logo')
                        ->label('Logo')
                        ->disk('local')
                        ->directory('appearance-uploads')
                        ->visibility('private')
                        ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])
                        ->maxSize(4096)
                        ->helperText('PNG, JPEG of WebP, maximaal 4 MB. Geen SVG: dat is een document dat script kan bevatten.'),
                ]),
            Section::make('Kleuren')
                ->schema([
                    $colour('primary'),
                    $colour('secondary'),
                    $colour('accent'),
                    $colour('success'),
                    $colour('warning'),
                    $colour('danger'),
                ])
                ->columns(3),
            Section::make('Vorm')
                ->schema([
                    TextInput::make('radius')->label('Afronding (px)')->numeric()->required()->minValue(0)->maxValue(32),
                    Select::make('density')
                        ->label('Dichtheid')
                        ->options(array_combine(ThemeTokens::DENSITIES, ThemeTokens::DENSITIES))
                        ->required(),
                    Select::make('font_stack')
                        ->label('Lettertype')
                        // FONT_STACKS maps a name to the CSS it renders; the form chooses
                        // the name, never the CSS.
                        ->options(array_combine(array_keys(ThemeTokens::FONT_STACKS), array_keys(ThemeTokens::FONT_STACKS)))
                        ->required(),
                    Select::make('mode')
                        ->label('Standaardweergave')
                        ->options(array_combine(ThemeTokens::MODES, ThemeTokens::MODES))
                        ->required(),
                ])
                ->columns(2),
            Section::make('Huidig logo')
                ->description('Een nieuw logo vervangt dit; verwijderen zet het meegeleverde logo terug.')
                ->schema([
                    Actions::make([
                        Action::make('removeLogo')
                            ->label('Logo verwijderen')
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
                            ->label('Opslaan')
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
            $tokens = ThemeTokens::fromArray($this->tokenInput($state));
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

        $this->form->fill([...$this->form->getState(), 'logo' => null]);

        Notification::make()->title('Weergave opgeslagen')->success()->send();
    }

    public function removeLogo(): void
    {
        $instance = app(Instance::class);

        app(LogoRenditions::class)->forget($instance->slug);
        $this->dispatchAppearance($instance, ThemeTokens::fromArray([
            ...$this->current()->tokens()->toArray(),
            'logo' => null,
        ]));

        Notification::make()->title('Logo verwijderd')->success()->send();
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

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function tokenInput(array $state): array
    {
        return [
            'brand' => (string) $state['brand'],
            'logo' => $this->current()->tokens()->logo,
            'primary' => (string) $state['primary'],
            'secondary' => (string) $state['secondary'],
            'accent' => (string) $state['accent'],
            'success' => (string) $state['success'],
            'warning' => (string) $state['warning'],
            'danger' => (string) $state['danger'],
            'radius' => (int) $state['radius'],
            'density' => (string) $state['density'],
            'font_stack' => (string) $state['font_stack'],
            'mode' => (string) $state['mode'],
        ];
    }

    private function refuse(string $reason): void
    {
        Notification::make()->title('Deze waarden zijn niet geldig')->body($reason)->danger()->send();
    }

    private function current(): CurrentAppearance
    {
        return app(CurrentAppearance::class);
    }
}
