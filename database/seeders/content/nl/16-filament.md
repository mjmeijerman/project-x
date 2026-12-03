---
title: Filament — een admin-panel zonder CRUD-code
order: 16
slug: filament
minutes: 45
---

# Filament — een admin-panel zonder CRUD-code

## Wat je hier leert

- `php artisan install` van Filament en wat `filament:install --panels` aanmaakt.
- Een resource genereren met `make:filament-resource` en waar de onderdelen staan (v5-structuur).
- Formulieren en tabellen: `TextInput`, `Select::make()->relationship()`, `IconColumn`, `TernaryFilter`.
- Policies koppelen: Filament vraagt je policy, je schrijft geen tweede autorisatie.
- `canAccessPanel()` op je `User`, en waarom een panel zonder die check open staat.

## Uitleg

Filament is een admin-framework bovenop Livewire: het genereert per model een resource met een tabel,
een formulier en drie pagina's (lijst, aanmaken, bewerken). Je schrijft geen controllers en geen routes.
Wat je wél schrijft zijn de velden, de kolommen en de acties — en dat is precies het deel dat per
applicatie verschilt.

Voor een developer uit Symfony is de vergelijking EasyAdmin: hetzelfde idee (een resource-class
beschrijft een CRUD-scherm), met twee verschillen. Filament is Livewire-gebaseerd, dus elk scherm is een
component die zijn state over Ajax bijhoudt, en Filament heeft een eigen panel-concept met meerdere
panels, widgets en thema's in één applicatie.

**Installeren.** Twee stappen:

```bash
php /tmp/bin/composer require filament/filament -W
php artisan filament:install --panels
```

Het eerste haalt Filament en Livewire binnen (op deze machine Filament 5.12). Het tweede maakt een
`PanelProvider` aan in `app/Providers/Filament/AdminPanelProvider.php` en publiceert de assets. Dat
laatste is essentieel: zonder gepubliceerde assets laadt het panel zonder CSS, en dan denk je dat je
installatie stuk is.

**Het panel.** De provider is de configuratie van je admin-omgeving:

```php
return $panel
    ->default()
    ->id('admin')
    ->path('admin')
    ->login()
    ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
    ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
    ->widgets([CourseStats::class, AccountWidget::class])
    ->middleware([...])
    ->authMiddleware([Authenticate::class]);
```

`discoverResources()` is de reden dat je nooit een resource hoeft te registreren: hij scant de map. Een
resource toevoegen is een bestand toevoegen. Meerdere panels (bijvoorbeeld `admin` en `klant`) zijn
twee providers met een eigen `->path()` en een eigen `canAccessPanel()`-check.

**Toegang.** Standaard kan **elke** ingelogde gebruiker in het panel. Dat is de eerste fout die je
maakt: je test met een admin-account, alles werkt, en een klant kan je admin-omgeving in. De fix is één
interface:

```php
class User extends Authenticatable implements FilamentUser
{
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_admin === true || $this->role === 'admin';
    }
}
```

Zonder die method geeft Filament je een `403`-melding in de log zodra je `FilamentUser` implementeert,
dus de interface zonder method is geen stille fout — maar de interface vergeten is dat wel.

**Een resource.** `php artisan make:filament-resource Course` maakt in Filament 5 vijf bestanden:

```
app/Filament/Resources/Courses/CourseResource.php
app/Filament/Resources/Courses/Schemas/CourseForm.php
app/Filament/Resources/Courses/Tables/CoursesTable.php
app/Filament/Resources/Courses/Pages/ListCourses.php
app/Filament/Resources/Courses/Pages/CreateCourse.php
app/Filament/Resources/Courses/Pages/EditCourse.php
```

Die scheiding is het belangrijkste verschil met Filament 3 (waar alles in één resource-class stond): het
formulier en de tabel zijn eigen classes met een `configure()`-method. Dat maakt ze testbaar en het
maakt de resource-class leesbaar.

Een formulier is een lijst componenten:

```php
return $schema->components([
    TextInput::make('title')->label('Titel')->required()->maxLength(255),
    Select::make('owner_id')->relationship('owner', 'name')->searchable()->required(),
    Toggle::make('published')->label('Gepubliceerd'),
]);
```

`->relationship('owner', 'name')` is de functie waar je in EasyAdmin een `EntityType` met een
query-builder voor schrijft: Filament leest de relatie, vult een zoekbare select, en slaat de juiste
foreign key op. `->required()` correspondeert met je validatieregels, maar vervangt ze niet: je
FormRequest-regels gelden niet in Filament, dus je zet de regels hier opnieuw (of je verhuist ze naar
één plek, bijvoorbeeld een `rules()`-method op een DTO).

Een tabel is een lijst kolommen:

```php
return $table
    ->columns([
        TextColumn::make('title')->searchable()->sortable(),
        TextColumn::make('owner.name')->label('Eigenaar')->sortable(),
        IconColumn::make('published')->boolean(),
        TextColumn::make('enrollments_count')->counts('enrollments'),
        TextColumn::make('created_at')->dateTime('d-m-Y')->sortable(),
    ])
    ->filters([TernaryFilter::make('published')])
    ->recordActions([EditAction::make()])
    ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
```

`->counts('enrollments')` is `withCount()` uit module 15, maar dan in een tabelkolom: Filament zet de
subquery zelf in elkaar. `searchable()` en `sortable()` zijn niet cosmetisch — ze zetten een `where like`
en een `order by` op de query, en zonder index daarop is je admin-panel traag bij 100.000 rijen.

**Policies.** Filament vraagt je bestaande policy. Heb je `CoursePolicy` met `viewAny`, `create`,
`update`, `delete`, dan verbergt Filament automatisch de knoppen die de gebruiker niet mag gebruiken, en
weigert hij de pagina's. Je schrijft dus geen tweede autorisatielaag; je zorgt dat de policy compleet is.
Dat is de sterkste reden om module 10 eerst te doen.

**Widgets.** Een dashboard-widget is een class met een `getStats()`:

```php
class CourseStats extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        return [
            Stat::make('Cursussen', (string) Course::query()->count()),
            Stat::make('Gepubliceerd', (string) Course::query()->where('published', true)->count()),
        ];
    }
}
```

Registreren in de provider met `->widgets([...])` of via `->discoverWidgets()`. Elke widget is een
Livewire-component, dus hij ververst zichzelf met `->pollInterval`. Zet dat niet op vijf seconden voor
tien tellers: dat is tien queries per vijf seconden per open tab.

**Wat je niet doet.** Geen Filament-resource voor alles. Een resource is een scherm voor een beheerder;
je klantportaal bouw je in Blade of Vue. En geen business-logica in de resource: de `EditCourse`-pagina
roept je service of je model aan, niet een eigen implementatie van "publiceren".

**Navigatie, groepen en snelheid.** Wil je meer dan tien resources, dan groepeer je ze met
`protected static ?string $navigationGroup = 'Catalogus';` en zet je de volgorde met
`$navigationSort`. Zonder groepen wordt de zijbalk een lange lijst die niemand leest. En let op de
tabel: elke `TextColumn::make('owner.name')` doet een join of een extra query per rij als je hem niet
eager laadt. Filament laadt relaties voor kolommen meestal zelf, maar bij een kolom met een
`->getStateUsing(fn ($record) => ...)` die iets ophaalt, betaal je het per rij. Meet het met de query
teller uit module 15 voordat je een dashboard met tien kolommen oplevert.

## Klaar als

- [ ] `php artisan route:list --path=admin` toont `admin/courses`, `admin/courses/create` en `admin/courses/{record}/edit`.
- [ ] `php artisan route:list --path=admin` toont ook `admin/login`.
- [ ] `./vendor/bin/pest tests/Feature/FilamentPanelTest.php` is groen.
- [ ] `curl -s -o /dev/null -w '%{http_code}' localhost:8000/admin/login` print `200`.
- [ ] `grep -n 'canAccessPanel' app/Models/User.php` print een regel.
- [ ] `ls public/css/filament/filament/app.css` bestaat (assets gepubliceerd).
- [ ] `./vendor/bin/pest` blijft groen.
