---
title: De service container en providers
order: 8
slug: container
minutes: 45
---

# De service container en providers

## Wat je hier leert

- Wat de container doet bij `app(CourseRepository::class)` en waarom het meeste autowiring is.
- `bind`, `singleton`, `scoped`, `instance` — en wanneer welke.
- Een interface aan een implementatie binden, en contextual binding voor uitzonderingen.
- Service providers: `register()` versus `boot()`, en waar ze geregistreerd staan.
- Facades als statische proxy: hoe ze werken, waarom ze testbaar zijn, en waar ze je nek kosten.

## Uitleg

In Symfony bouw je een `services.yaml`, geef je elke service een id, een class en argumenten, en
compileert de container dat weg tot een PHP-class met getters. In Laravel is er geen YAML, geen
compilatie en geen expliciete id: je vraagt `CourseRepository::class` en de container maakt hem, met
reflectie, op het moment dat je hem nodig hebt.

Dat is de hele kern. De rest van deze module is wat je doet als reflectie niet genoeg is: interfaces
binden, singletons, contextual binding, en providers als de plek waar die configuratie staat. En
facades, die statisch lijken maar het niet zijn.

De container lost classes op. Vraagt iets een `CourseRepository` en heeft die class een constructor
zonder verplichte argumenten, dan maakt de container hem, en onthoudt niets:

```php
final class CourseRepository
{
    public function __construct(private readonly LoggerInterface $logger) {}
}

// overal in je app:
$repo = app(CourseRepository::class);
```

In een controller, een listener of een job hoef je `app()` niet te gebruiken: Laravel injecteert zelf.
Dat is dezelfde autowiring als in Symfony, met één verschil dat je moet weten: Symfony faalt bij het
*compileren* van de container als een argument niet bestaat, Laravel faalt bij het *eerste request* dat
die class nodig heeft. Een fout in je binding merk je dus later, en in productie, niet bij
`cache:warmup`.

**Bindings.** Reflectie kan geen interface invullen. Die moet je binden, in een service provider:

```php
use App\Contracts\CertificateStorage;
use App\Services\FilesystemCertificateStorage;

$this->app->bind(CertificateStorage::class, FilesystemCertificateStorage::class);
```

Vier varianten die je moet kennen:

```php
// elke keer een nieuwe instantie
$this->app->bind(CertificateStorage::class, FilesystemCertificateStorage::class);

// één instantie per applicatie (per request onder PHP-FPM)
$this->app->singleton(CertificateStorage::class, FilesystemCertificateStorage::class);

// één instantie per request, vers per Octane-request
$this->app->scoped(CertificateStorage::class, fn () => new FilesystemCertificateStorage());

// een bestaand object, bijvoorbeeld in een test
$this->app->instance(CertificateStorage::class, $fake);
```

Sluit je een class aan op een interface met een constructor die extra argumenten nodig heeft, dan geef
je een closure:

```php
$this->app->singleton(CertificateIssuer::class, function ($app): CertificateIssuer {
    return new CertificateIssuer(
        $app->make(CertificateStorage::class),
        $app->make(PdfRenderer::class),
        config('certificates.default_validity_days'),
    );
});
```

**Contextual binding** is de oplossing voor "deze class wil een andere implementatie dan de rest".
Typisch voorbeeld: je scheduler wil een andere cache dan je webrequests.

```php
$this->app->when(ReportGenerator::class)
    ->needs(CertificateStorage::class)
    ->give(S3CertificateStorage::class);
```

Dat is Symfony's `bind` met een `when`-conditie, en het is precies even verwarrend. Gebruik het
spaarzaam: elke contextuele binding is een uitzondering die een lezer moet kennen.

**Providers.** `app/Providers/AppServiceProvider.php` is de standaardplek. Bestaat je applicatie uit
meer dan één module, maak dan per module een provider:

```bash
php artisan make:provider CertificateServiceProvider
php artisan make:provider EventServiceProvider
```

Sinds Laravel 11 registreer je ze in `bootstrap/providers.php`, niet meer in `config/app.php`:

```php
<?php
// bootstrap/providers.php

return [
    App\Providers\AppServiceProvider::class,
    App\Providers\CertificateServiceProvider::class,
];
```

Het onderscheid tussen de twee methods is belangrijk en wordt vaak verkeerd gedaan:

- `register()` draait voor alle andere providers. Hier bind je dingen. Je mag hier **geen** andere
  services resolven, want die zijn misschien nog niet geregistreerd.
- `boot()` draait na alle `register()`-methods. Hier registreer je routes, views, Blade-directives,
  observers, en `Model::preventLazyLoading()`.

Regel die je in een review kunt gebruiken: staat er een `make()` of `app()` in `register()`, dan is het
fout.

Providers hebben twee versnellingen die je moet kennen voordat je een grote applicatie bouwt.
`$this->app->bind()` in `register()` is de normale weg. Maar een provider die alleen bindings doet, kun
je deferrable maken: `protected bool $defer = true;` plus een `provides()`-methode, en Laravel registreert
hem pas als een van die bindings wordt opgevraagd. Dat is Symfony's lazy service, en het scheelt bij grote
applicaties tientallen onnodige providers per request.

Verder helpt `php artisan about` je zien welke providers er écht geregistreerd zijn, en
`php artisan clear-compiled` als je een oude provider-cache vermoedt. En heb je een class buiten de
HTTP-laag nodig — in een command, een test, een queue-job — dan is `app(SomeService::class)` dezelfde
container; er is geen tweede bootstrap. Dat is het grote verschil met Symfony, waar de console-kernel en
de HTTP-kernel aparte werelden zijn.

**Facades.** `Cache::get()`, `Route::get()`, `Log::info()` — het zijn statische aanroepen op classes die
geen statische methods hebben. Een facade is een proxy: `Cache::get()` roept
`$app['cache']->get()` aan via `__callStatic`. De `getFacadeAccessor()` bepaalt welke sleutel in de
container wordt opgezocht:

```php
<?php
// app/Facades/Certificates.php

namespace App\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static string issue(\App\Models\Enrollment $enrollment)
 * @method static bool valid(string $code)
 *
 * @see \App\Services\CertificateIssuer
 */
class Certificates extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \App\Contracts\CertificateIssuer::class;
    }
}
```

Waarom dit geen slechte praktijk is: de aanroep gaat via de container, dus in een test kun je
`Certificates::shouldReceive('issue')->once()` doen of `$this->app->instance(...)` zetten, en dan
test je dezelfde code tegen een fake. Symfony's alternatief is een service injecteren en die mocken —
even goed, meer regels. Het echte gevaar van facades is niet testbaarheid maar **verstoppen**: je ziet
in een methodesignature niet meer wat de class nodig heeft. De compensatie is dezelfde als bij
Doctrine's `EntityManager`: gebruik facades in controllers, jobs en commands, en injecteer gewone
services in je domeinclasses.

De `@method`-annotaties in de docblock zijn niet cosmetisch: zonder die regels begrijpt Larastan (fase
2, module 12) je facade-aanroepen niet en krijg je level 8 nooit groen.

## Klaar als

- [ ] `php artisan tinker --execute="echo get_class(app(App\Contracts\CertificateStorage::class));"` print `App\Services\FilesystemCertificateStorage`.
- [ ] `php artisan tinker --execute="echo app(App\Contracts\CertificateStorage::class) === app(App\Contracts\CertificateStorage::class) ? 'singleton' : 'nieuw';"` print `singleton`.
- [ ] `grep -n 'singleton' app/Providers/CertificateServiceProvider.php` print een regel.
- [ ] `grep -n 'when(' app/Providers/CertificateServiceProvider.php` print een regel (contextuele binding).
- [ ] `php artisan route:list --path=certificaten` toont je route.
- [ ] `curl -s -o /dev/null -w '%{http_code}' localhost:8000/certificaten/BESTAAT-NIET` print `404`.
- [ ] `php artisan config:clear && php artisan about` blijft foutloos.
- [ ] `php artisan test` blijft groen — met in een test `$this->app->instance(CertificateStorage::class, new InMemoryCertificateStorage())`.
