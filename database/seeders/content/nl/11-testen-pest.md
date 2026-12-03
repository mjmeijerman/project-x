---
title: Testen met Pest
order: 11
slug: testen-pest
minutes: 60
---

# Testen met Pest

## Wat je hier leert

- Pest installeren naast een bestaande PHPUnit-setup, en wat `tests/Pest.php` doet.
- `RefreshDatabase`, factories en states: een test die zijn eigen data maakt.
- Feature-test versus unit-test: wat je waar bewijst.
- `Http::fake`, `Queue::fake`, `Event::fake` — en wanneer een fake je test waardeloos maakt.
- Datasets en arch-tests, inclusief de valkuil dat een arch-test buiten je testsuite niet draait.

## Uitleg

Pest is PHPUnit met een laag erover: dezelfde runner, dezelfde assertions, minder class-boilerplate. Je
hoeft je PHPUnit-kennis niet weg te gooien — `expect($x)->toBeTrue()` is een dunne schil om
`assertTrue()`. Wat je wint is leesbaarheid en datasets; wat je verliest is de expliciete `setUp()`-
structuur die je in Symfony gewend bent.

Deze module gaat over de opzet (Pest naast PHPUnit in Laravel 13 kost één `composer require` en één
`tests/Pest.php`), over de vier soorten tests die je nodig hebt, en over de fakes waarmee je netwerk,
queues en events uit je test houdt.

**Installeren.** In een Laravel 13-project met PHPUnit 12:

```bash
php /tmp/bin/composer require --dev pestphp/pest pestphp/pest-plugin-laravel -W
```

Die `-W` (`--with-all-dependencies`) is niet optioneel. Zonder `-W` blijft de lock staan en krijg je
`Your requirements could not be resolved` omdat de framework-pakketten en Pest elkaar via PHPUnit
tegenspreken. Met `-W` lost Composer het op en heb je `./vendor/bin/pest`.

Daarna is er één bestand dat alles bindt:

```php
<?php
// tests/Pest.php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');
```

Dit zegt: elke test in `tests/Feature` erft `Tests\TestCase` (dus de Laravel-app staat klaar) en
gebruikt `RefreshDatabase` (dus de database is per test schoon). Zonder deze regel krijg je
`Call to undefined method …::get()` — de test erft dan `PHPUnit\Framework\TestCase` en er is geen app.
Dat is de eerste fout die iedereen tegenkomt, en de melding wijst niet naar de oorzaak.

**Feature of unit.** Een feature-test gaat door de HTTP-laag: `$this->get()`, `$this->post()`,
middleware, CSRF, sessie. Een unit-test test één class zonder app, zonder database, zonder HTTP. Vuistregel:
de business-regel in een unit-test, de bedrading in een feature-test. Een `PriceFormatter` met drie
randgevallen hoort in unit; "een gast wordt naar `/login` gestuurd" hoort in feature.

**Factories.** Elke factory is een functie die een geldige rij maakt:

```php
$owner = User::factory()->create(['role' => 'author']);
$course = Course::factory()->for($owner, 'owner')->create();
```

`for()` zet de foreign key en maakt de relatie expliciet leesbaar. States groepeer je in de factory:

```php
public function published(): static
{
    return $this->state(fn (): array => ['published' => true]);
}
```

Dan is `Course::factory()->published()->create()` één regel die zegt wat je nodig hebt. Dit is het
grootste verschil met Doctrine-fixtures: geen gedeelde fixture-set, geen `loadFixtures()`, elke test
maakt precies wat hij nodig heeft.

**Fakes.** Laravel vervangt een service door een fake in de container:

```php
Http::fake(['billing.test/coupons/*' => Http::response(['code' => 'VROEG', 'percent' => 15])]);
Queue::fake();
Event::fake();
Bus::fake();
Notification::fake();
Storage::fake('local');
```

Na de actie assert je wat er gebeurde:

```php
Http::assertSent(fn ($request) => $request->url() === 'https://billing.test/coupons/VROEG');
Queue::assertPushed(SendCertificateMail::class, fn ($job) => $job->enrollmentId === 42);
```

Twee waarschuwingen. Ten eerste: `Http::fake()` zonder argumenten blokkeert **alle** uitgaande requests
en geeft een lege 200 — een test die daarmee groen is, bewijst niets over de echte API. Fake zo smal
mogelijk: één URL-patroon. Ten tweede: `Queue::fake()` betekent dat je job-body nooit draait. Is de job
zelf de business-logica, test hem dan los: `(new SendCertificateMail(42))->handle()` met een echte
database.

**Datasets.** Eén test, veel gevallen:

```php
it('formatteert centen als euro', function (int $cents, string $expected): void {
    expect((new PriceFormatter)->format($cents))->toBe($expected);
})->with([
    'nul' => [0, '0,00 EUR'],
    'normaal' => [1250, '12,50 EUR'],
    'negatief' => [-500, '-5,00 EUR'],
]);
```

De sleutels (`'nul'`, `'normaal'`) worden de testnamen in de uitvoer, dus je ziet meteen welk geval
faalt. Dit is de Pest-functie die je het vaakst zult gebruiken.

**Arch-tests.** Pest kan je codebase regels opleggen:

```php
arch('geen debug-aanroepen in app/')
    ->expect(['dd', 'dump', 'var_dump'])
    ->not->toBeUsed();

arch('controllers zijn final')
    ->expect('App\Http\Controllers')
    ->classes()
    ->toBeFinal()
    ->ignoring('App\Http\Controllers\Controller');
```

Dit is de test die je code-conventies laat afdwingen in CI in plaats van in een review. Twee dingen die
je moet weten. `ignoring()` is nodig voor de abstracte basiscontroller. En de valkuil die me een half
uur kostte: staat het bestand op `tests/ArchTest.php`, dan draait het **niet** mee, want `phpunit.xml`
definieert alleen de suites `Unit` en `Feature`. Zet arch-tests in `tests/Unit/ArchTest.php`, of voeg een
eigen suite toe.

**Wat je draait.**

```bash
./vendor/bin/pest                  # alles
./vendor/bin/pest tests/Unit       # één map
./vendor/bin/pest --filter=Coupon  # tests waar "Coupon" in de naam zit
./vendor/bin/pest --testsuite=Unit
./vendor/bin/pest --compact        # kortere uitvoer
```

`php artisan test` is een wrapper om dezelfde runner; die werkt ook, en geeft Laravel's eigen
samenvatting. Coverage (`--coverage`) vraagt om Xdebug of PCOV; zonder die extensie weigert Pest, en dat
is geen bug maar een ontbrekende extensie.

**Waar je tests staan.** `phpunit.xml` definieert twee testsuites: `Unit` en `Feature`. Een test in
`tests/` zelf (bijvoorbeeld een arch-test) wordt daardoor **niet** meegedraaid — je ziet hem alleen als
je hem los aanroept. Dat is een valkuil die je een groene arch-test kost: `tests/ArchTest.php`
bestaat, ziet er goed uit, en wordt door `./vendor/bin/pest` nooit uitgevoerd. Zet arch-tests in
`tests/Unit/`. `--parallel`
vraagt om `pestphp/pest-plugin-parallel`; zonder dat pakket weigert Pest met een duidelijke melding.
En `--compact` is de vlag die je in CI wilt: één regel per test in plaats van een boom, want in een
pipeline leest niemand vierhonderd regels groen.

## Klaar als

- [ ] `./vendor/bin/pest` print `passed` met minstens 20 tests.
- [ ] `./vendor/bin/pest tests/Unit` is groen, inclusief de arch-tests.
- [ ] `./vendor/bin/pest --filter=Coupon` print twee groene tests.
- [ ] `./vendor/bin/pest --testsuite=Unit` is groen.
- [ ] `./vendor/bin/pest --compact` is groen, en de arch-test faalt zodra je `dd()` in een controller zet.
- [ ] `php artisan test` geeft dezelfde uitslag als `./vendor/bin/pest`.
