---
title: De request-levenscyclus
order: 1
slug: levenscyclus
minutes: 40
---

# De request-levenscyclus

## Wat je hier leert

- Wat `public/index.php` doet en waarom het zo kort is.
- Hoe `bootstrap/app.php` sinds Laravel 11 de oude `Http/Kernel.php` vervangt.
- De middleware-pipeline als vervanger van Symfony's kernel-events.
- Waar de service container wordt gebouwd en wanneer hij écht iets oplost.
- De mapstructuur van Laravel naast die van Symfony.

## Uitleg

In Symfony ken je het pad: `public/index.php` → `Kernel::handle()` → `HttpKernel` → event
`kernel.request` → router → controller → event `kernel.response` → `kernel.terminate`. Laravel doet
hetzelfde, met andere namen en één belangrijk verschil: er is geen gecompileerde container en geen
eventdispatcher die je request opdeelt. Laravel gebruikt een middleware-pipeline, net als PSR-15,
en de container wordt lazy via reflectie gevuld.

Deze module volgt één request van intrede tot afhandeling. Als je dit een keer echt hebt gezien, kun
je elke Laravel-foutmelding plaatsen: zit het in de bootstrap, in de middleware, in de router of in de
controller?

Alles begint bij de document root. `public/index.php` is het enige bestand dat je webserver hoeft te
kennen en het is expres klein:

```php
<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

require __DIR__.'/../vendor/autoload.php';

(require_once __DIR__.'/../bootstrap/app.php')
    ->handleRequest(Request::capture());
```

Drie dingen gebeuren hier: Composer's autoloader wordt geladen, `bootstrap/app.php` geeft een
`Application` terug, en die applicatie verwerkt het request. `Request::capture()` is Laravel's
equivalent van Symfony's `Request::createFromGlobals()`.

`bootstrap/app.php` is sinds Laravel 11 het centrale opstartbestand. Het is geen klasse meer maar een
configureerbare `Application`:

```php
<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(\App\Http\Middleware\TraceRequest::class);
        $middleware->alias(['verified' => \App\Http\Middleware\EnsureEmailIsVerified::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
```

Tot Laravel 10 stond dit in `app/Http/Kernel.php` met arrays als `$middleware`, `$middlewareGroups` en
`$middlewareAliases`, plus `app/Console/Kernel.php` voor scheduled tasks. Laravel 11 heeft die twee
klassen geschrapt en de inhoud naar dit bestand verplaatst. Je zult in vacatureteksten en oude
projecten nog `Http/Kernel.php` tegenkomen; het concept is identiek, de plek is anders.

**De pipeline.** `handleRequest()` bouwt de HTTP-kernel, die het request door een stapel middleware
duwt. Elke middleware krijgt het request en een `$next`-closure; hij kan ervoor en erna iets doen:

```text
index.php
  └─ Application::handleRequest()
      ├─ TrustProxies, PreventRequestsDuringMaintenance, ValidatePostSize,
      │  TrimStrings, ConvertEmptyStringsToNull        (globale middleware)
      ├─ EncryptCookies, AddQueuedCookiesToResponse, StartSession,
      │  ShareErrorsFromSession, VerifyCsrfToken,
      │  SubstituteBindings                              (web-groep)
      ├─ Router::dispatch()  → route gevonden, model-binding opgelost
      ├─ jouw controller → Response
      └─ terug door dezelfde middleware, in omgekeerde volgorde
          └─ Response naar de browser, daarna terminate()
```

Dat is dezelfde vorm als Symfony's `kernel.request` en `kernel.response`, maar zonder losse
listeners: de volgorde is de volgorde van de array, en je ziet hem in één bestand. Waar Symfony een
event heeft (`kernel.controller`, `kernel.exception`), heeft Laravel meestal een middleware of een
`catch`-blok in `bootstrap/app.php`.

Exceptions gaan een andere route dan in Symfony. Waar Symfony een `kernel.exception`-event met listeners
heeft, heeft Laravel één `Handler` (`Illuminate\Foundation\Exceptions\Handler`) die je in
`bootstrap/app.php` met `withExceptions()` configureert. Daar zet je `->render()`-closures voor je eigen
exceptions, `->report()` voor logging en `->dontReport()` voor ruis. Het resultaat is hetzelfde: een
exception wordt omgezet in een response — HTML met een foutpagina in `local`, of JSON bij
`Accept: application/json`.

Twee details die het debuggen sneller maken. De route `/up` bestaat standaard en is bedoeld voor je load
balancer of Bitbucket-pipeline: hij draait de kernel zonder database en geeft 200 als de applicatie
opstart. En onder Octane of een queue-worker wordt de applicatie één keer geboot en daarna hergebruikt:
de container is dan niet per request leeg, dus state hoort in een `scoped`-binding of in het request. Dat
is exact hetzelfde probleem als bij Symfony's langlopende Messenger-worker.

**De container.** Laravel's container (`Illuminate\Foundation\Application`, die
`Container` extends) wordt bij de eerste `composer`-autoload aangemaakt en daarna gevuld met
bindings die in `bootstrap/providers.php`, `config/app.php` en de framework-providers staan. Anders
dan Symfony's `ContainerBuilder` compileert Laravel niets weg: hij lost een class op het moment dat
je hem vraagt, met reflectie, en onthoudt het resultaat als singleton. Daarom is `php artisan
config:cache` (config in één PHP-array) en `optimize` (o.a. route-cache) het enige echte
performance-werk, en niet de container.

Nog drie middleware-feiten die je als Symfony-developer verrassen. Er is geen `priority`-getal zoals bij
Symfony's `kernel.event_subscriber`: Laravel heeft een vaste lijst in de HTTP-kernel en
`$middleware->priority([...])` in `bootstrap/app.php` om die te overschrijven — doe dat alleen als twee
middleware echt in de verkeerde volgorde staan (authenticatie vóór sessie is de klassieker). Middleware is
in Laravel een gewone class met `handle(Request $request, Closure $next)`, dus je test hem met een
request-object en een closure, zonder kernel. En `terminate()` bestaat nog: code die ná het versturen van
de response draait, zoals het wegschrijven van een logregel of een analytics-ping.

**Waar je code staat.** `routes/web.php` wordt geladen door `withRouting()`; de router zoekt de
route, past `SubstituteBindings` toe (route-model binding, module 02) en roept de controller aan via
de container. Een controller die in zijn constructor een `CourseRepository` vraagt, krijgt hem
zonder dat je iets registreert, zolang de class zelf oplosbaar is.

De volgorde die je moet onthouden als je debugt:

1. `public/index.php` — autoload + app.
2. `bootstrap/app.php` — routing, middleware, exception handling.
3. Globale middleware → route-middleware → controller.
4. Response terug door de middleware.
5. `terminate()` — `terminable` middleware draait na het versturen van de response (handig voor
   logging of queue-pushes).

## Klaar als

- [ ] `php artisan route:list -v` toont `App\Http\Middleware\TraceRequest` bij de route `/up`.
- [ ] `curl -si localhost:8000/up | grep -i x-trace` print een regel met een id.
- [ ] `tail -n 5 storage/logs/laravel.log` toont `trace.in` en daarna `trace.uit` met hetzelfde id.
- [ ] `php artisan config:clear` en opnieuw curl geeft hetzelfde resultaat (dus geen cache-verrassing).
- [ ] `php artisan about` blijft foutloos na je wijziging.
