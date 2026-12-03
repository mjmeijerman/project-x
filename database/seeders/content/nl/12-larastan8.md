---
title: Larastan level 8 en Pint
order: 12
slug: larastan8
minutes: 50
---

# Larastan level 8 en Pint

## Wat je hier leert

- Larastan installeren en `phpstan.neon` op level 8 zetten.
- Generics op relaties: waarom `/** @return BelongsTo<User, $this> */` en wat het vangt.
- `@property`, `@property-read` en `@morph` correct annoteren.
- Een baseline als schuld-registratie, en waarom "geen baseline" het streven is.
- Pint met `declare_strict_types`, en de volgorde: Pint eerst, dan PHPStan, dan tests.

## Uitleg

PHPStan kent je code niet, dus levert Larastan de Laravel-extensie: die vertelt PHPStan wat
`belongsTo()` teruggeeft, wat `$request->validate()` oplevert en wat een facade-aanroep betekent. Zonder
Larastan is level 8 op een Laravel-project onhaalbaar; met Larastan is het een middag werk.

Level 8 is het hoogste officiële level. Wat het toevoegt ten opzichte van level 7 is één regel:
`null` mag niet meer stilzwijgend gebruikt worden. Elke `Model::find()` kan `null` zijn, elke
`$request->user()` ook, en level 8 eist dat je dat afvangt. Dat is precies de klasse fouten die in
productie een 500 geven.

**Installeren.**

```bash
php /tmp/bin/composer require --dev larastan/larastan laravel/pint -W
```

Dan een `phpstan.neon` in de root:

```neon
includes:
    - vendor/larastan/larastan/extension.neon

parameters:
    paths:
        - app/
    level: 8
```

`./vendor/bin/phpstan analyse --no-progress` is je commando. `--no-progress` is niet cosmetisch: zonder
die flag schrijft PHPStan een lopende balk naar stderr en dat maakt CI-logs onleesbaar.

**Wat Larastan toevoegt.** Zonder extensie ziet PHPStan `Model::query()->latest()->paginate(20)` als
`mixed` en moet je overal casts zetten. Met de extensie weet hij dat het een
`LengthAwarePaginator<int, Course>` is, dat `$course->owner` een `User` is (of `null`), en dat
`Course::create([...])` een `Course` teruggeeft. De extensie leest je migraties en je casts, dus die
moeten kloppen: een kolom die in de migratie `nullable()` is en in je model niet als `?string` staat,
levert een level-8-fout op die je in je model moet oplossen.

**Generics op relaties.** Laravel's relatie-classes zijn generiek: `BelongsTo<TRelatedModel, TDeclaringModel>`.
De annotatie is niet optioneel op level 8, want zonder haar is `$course->owner` `mixed`:

```php
/** @return BelongsTo<User, $this> */
public function owner(): BelongsTo
{
    return $this->belongsTo(User::class, 'owner_id');
}
```

`$this` als tweede parameter is de moderne vorm: PHPStan vult het declaring model in en controleert dat
je de relatie op de juiste class definieert. Schrijf je hier per ongeluk het verkeerde model, dan zegt
PHPStan het meteen:

```
Type App\Models\Enrollment in generic type BelongsTo<App\Models\Enrollment, $this(App\Models\Course)>
in PHPDoc tag @return is not subtype of template type TRelatedModel
```

Dat is de fout die je wilt: een typefout in een docblock, gevonden voordat iemand `$course->owner->email`
aanroept op een `null`.

Voor de andere relaties is de vorm hetzelfde:

```php
/** @return HasMany<Module, $this> */
public function modules(): HasMany { … }

/** @return BelongsToMany<Enrollment, $this> */
public function enrollments(): BelongsToMany { … }

/** @return MorphMany<Attachment, $this> */
public function attachments(): MorphMany { … }

/** @return MorphTo<Model, $this> */
public function attachable(): MorphTo { … }
```

`MorphTo` is de lastigste: het doelmodel is niet bekend, dus `Model` als eerste parameter. Dat is
correct en niet vaag — het is echt onbekend.

**`@property` voor kolommen.** Larastan leest je migraties niet altijd (het kan wel met de
schema-integratie, maar dat is een aparte stap). Voor kolommen die je vaak gebruikt, of voor
`created_at` als `CarbonImmutable`, zet je ze in de class-docblock:

```php
/**
 * @property int $id
 * @property int $owner_id
 * @property string $title
 * @property bool $published
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property-read User|null $owner
 */
final class Course extends Model
{
```

`@property-read` voor relaties en accessors: PHPStan weet dan dat je er niet naar schrijft, en
IDE-autocomplete werkt. De regel die je aanhoudt: alleen kolommen die je écht gebruikt, anders wordt de
docblock een tweede migratie die uit de pas loopt.

**Baseline.** Een baseline legt bestaande fouten vast zodat je met een schone lei begint:

```bash
./vendor/bin/phpstan analyse --generate-baseline
```

Dat schrijft `phpstan-baseline.neon`, en je include't hem in `phpstan.neon`. Dit is schuld: elke regel in
de baseline is een fout die niemand meer ziet. Mijn regel: baseline alleen bij een erfenis-project, en
altijd met een aflopende opdracht ("elke sprint tien regels minder"). Op een nieuw project is de
baseline leeg en blijft hij leeg — PHPStan weigert zelfs een lege baseline te genereren zonder
`--allow-empty-baseline`, en dat is een goede hint.

**Pint.** Pint is Laravel's formatter (een wrapper om PHP-CS-Fixer). `./vendor/bin/pint` fixt,
`./vendor/bin/pint --test` controleert zonder te schrijven — dat laatste is wat CI draait. Met een
`pint.json` zet je strengere regels:

```json
{
    "preset": "laravel",
    "rules": {
        "declare_strict_types": true,
        "strict_comparison": true
    }
}
```

`declare_strict_types` zet `declare(strict_types=1);` boven elk bestand. Dat verandert runtime-gedrag:
`format(1250)` met een string `"1250"` gooit nu een `TypeError` in plaats van stil te coereren. Dat is de
bedoeling, en het is ook de reden dat je dit op een bestaand project niet blind aanzet: eerst Pint
draaien, dan tests, dan de fouten oplossen die `strict_types` aan het licht brengt.

**Volgorde in CI.** Pint (`--test`) → PHPStan → Pest. Formatteringsfouten kosten seconden, statische
fouten seconden, tests minuten. Je wilt de goedkoopste check eerst, zodat een verkeerde spatie je geen
twee minuten test tijd kost.

**De drie fouten die je op level 8 het vaakst ziet.** Een ontbrekend retourtype op een controllermethod
(`has no return type specified`), een `array` zonder waardetype (`array has no value type specified in
iterable type`), en een nullable model: `Course::find($id)->title` klaagt omdat `find()` `Course|null`
teruggeeft. Dat laatste is geen muggenzifterij — het is de null-pointer die je in productie een 500
geeft. Los het op met `findOrFail()` of een expliciete null-check, niet met `@var`.

## Klaar als

- [ ] `./vendor/bin/phpstan analyse --no-progress` print nul fouten.
- [ ] `./vendor/bin/phpstan analyse --no-progress app/Models` is groen.
- [ ] `grep -n 'level: 8' phpstan.neon` print een regel.
- [ ] `./vendor/bin/pint --test` print `passed`.
- [ ] `./vendor/bin/pest` blijft groen na `declare_strict_types`.
- [ ] `grep -rn '@return BelongsTo<' app/Models` print minstens één regel.
- [ ] Zet één relatie-annotatie op een verkeerd model en zie dat PHPStan faalt; zet hem terug.
