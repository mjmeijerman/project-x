---
title: Middleware, guards en authenticatie
order: 9
slug: middleware-auth
minutes: 45
---

# Middleware, guards en authenticatie

## Wat je hier leert

- Wat een middleware is, waar hij in de request-pijplijn zit, en wat `terminate()` doet.
- De `web`- en `api`-groep, en hoe je een eigen alias registreert in `bootstrap/app.php`.
- De `auth`-guard: sessie versus token, `Auth::attempt()`, `redirectGuestsTo()`.
- Rate limiting met `throttle` en een eigen `RateLimiter::for()`-definitie.
- Wanneer Breeze wel en niet, en waar Sanctum begint.

## Uitleg

In Symfony is middleware een event listener op `kernel.request` en heeft de security-laag een eigen
vocabulaire: firewalls, authenticators, `access_control`, en een token in een token storage. In Laravel
heet de buitenste laag **middleware**, de inloglaag **guard**, en heeft de guard geen firewall nodig: je
zegt `auth` en de guard kijkt in de sessie of in een Bearer-token.

Deze module gaat over die drie lagen: middleware als pijplijn, `auth` als guard-selector, en de
snelweg naar iets dat werkt zonder package (Breeze overslaan mag). Sanctum komt alleen op zijn plek:
voor API-tokens, niet voor je Blade-sessies.

Een middleware is een class met één method:

```php
public function handle(Request $request, Closure $next): Response
{
    // voor de controller
    $response = $next($request);
    // na de controller

    return $response;
}
```

De rest van de keten zit in `$next`: roep je hem niet aan, dan stopt het request. Dat is de enige
wet die je moet onthouden. Een `EnsureUserIsAdmin` die `abort(403)` doet, is dus een middleware die de
keten bewust niet vervolgt.

**Waar middleware in de pijplijn zit.** Het request komt binnen via `public/index.php`, gaat door de
HTTP-kernel, door de globale middleware (`TrustProxies`, `HandleCors`, `ValidatePostSize`, …), dan door
de route-middleware van de groep (`web` of `api`), dan door de middleware die je per route opgeeft, en
pas dan in de controller. De volgorde is niet willekeurig: `web` zet eerst de sessie en de CSRF-token
neer, zodat elke daaropvolgende middleware `$request->session()` kan gebruiken.

```php
// bootstrap/app.php, Laravel 11 en later
->withMiddleware(function (Middleware $middleware): void {
    $middleware->alias([
        'admin' => \App\Http\Middleware\EnsureUserIsAdmin::class,
    ]);

    $middleware->appendToGroup('web', \App\Http\Middleware\SetLocale::class);

    $middleware->redirectGuestsTo(fn () => route('login'));
})
```

In Laravel 10 stond dit in `app/Http/Kernel.php`. Is dat bestand er nog, dan werk je tegen Laravel 10 —
de `$middleware->`-API werkt daar niet.

**De middleware-groepen.** `web` bevat sessie, cookies, CSRF, foutafhandeling en
`SubstituteBindings` (route model binding). `api` bevat géén sessie en géén CSRF, maar wel
`throttle:api` en `SubstituteBindings`. Dat verschil is de reden dat een API-route geen `@csrf` nodig
heeft en een web-formulier wel. In `bootstrap/app.php` voeg je routes toe met
`->withRouting(web: ..., api: ..., )`; beide groepen worden dan automatisch toegepast.

**Guards.** Een guard beantwoordt één vraag: is er een gebruiker bij dit request? Laravel heeft er
twee die je nodig hebt:

- `session` — de standaard voor Blade. `Auth::attempt()` zet de user-id in de sessie.
- `sanctum` / `token` — voor API-clients met een `Authorization: Bearer …`-header.

Je kiest de guard per middleware: `->middleware('auth:sanctum')`. Zonder suffix pakt Laravel de
default-guard uit `config/auth.php`, en dat is `web` met driver `session`.

Inloggen met de sessie-guard is drie regels, en de derde regel is de belangrijkste:

```php
if (! Auth::attempt($login, $request->boolean('remember'))) {
    throw ValidationException::withMessages(['email' => 'Deze inloggegevens kloppen niet.']);
}

$request->session()->regenerate();   // sessie-fixatie voorkomen
```

`session()->regenerate()` geeft een nieuwe sessie-id en gooit de oude weg. Zonder die regel kan iemand
die een sessie-id heeft bemachtigd, na jouw login met diezelfde id verder werken. Symfony doet dit met
`$request->getSession()->migrate(true)` — dezelfde reden, andere naam.

Uitloggen is drie regels, en je moet ze alle drie doen: `Auth::logout()`, `session()->invalidate()`,
`session()->regenerateToken()`. De laatste ververst de CSRF-token, zodat een oud formulier niet
opnieuw werkt.

**Rate limiting.** `throttle:5,1` betekent vijf pogingen per minuut, per IP. Dat is een middleware die
de `RateLimiter`-facade gebruikt. Voor genaamde limieten definieer je zelf de sleutel:

```php
// app/Providers/AppServiceProvider.php, in boot()
RateLimiter::for('login', function (Request $request): Limit {
    return Limit::perMinute(5)->by($request->input('email').'|'.$request->ip());
});
```

Dan is de route `->middleware('throttle:login')`. Doe dit bij login altijd: per IP is te grof (een
kantoor deelt één IP) en per e-mail is te zwak (een aanvaller wisselt van e-mail). De combinatie is de
juiste sleutel. Symfony's `login_throttling` doet hetzelfde met een eigen limiter.

**Breeze, of zelf bouwen.** Breeze genereert login, registratie, wachtwoord-reset, e-mailverificatie en
profielbeheer als Blade-controllers en views. Voor een echt product is dat een prima startpunt. Voor
deze cursus bouwen we het zelf, om twee redenen: je leert wat `auth` echt doet, en je houdt de
afhankelijkheden klein. De vuistregel: Breeze als je binnen een dag een werkende auth-flow nodig hebt,
zelf bouwen als je de flow anders wilt dan Laravel's default (uitnodigingen, SSO, meerdere rollen bij
registratie).

**Sanctum in één alinea.** Sanctum geeft API-requests een token dat aan een user hangt, plus
cookie-gebaseerde SPA-authenticatie. Voor een mobiele app of een CLI: `$user->createToken('ci')->plainTextToken`,
en de client stuurt `Authorization: Bearer <token>`. Voor een Vue-SPA binnen hetzelfde domein: de
cookie-flow, en dan hoef je zelf geen tokens uit te delen. Gebruik het niet voor Blade-sessies — dat is
dubbele auth en dubbele bugs.

**Sessie of token, en waar de middleware staat.** Een `auth`-middleware zonder bron van identiteit
controleert niets: de guard moet weten waar de gebruiker vandaan komt. Voor een Blade-applicatie is dat
de sessie (`SESSION_DRIVER=database` in productie, `file` lokaal), voor een API een Sanctum-token. Dat
is één bestand (`config/auth.php`) met twee guards, en het bepaalt waar welke middleware staat: `auth`
in de web-groep, `auth:sanctum` op je API-routes. Draai je ze om, dan redirect een API je naar een
loginpagina in plaats van een 401 te geven — de klassieke fout bij een API naast een Blade-app.

## Klaar als

- [ ] `php artisan route:list --path=dashboard -v` toont `auth` in de middlewarelijst.
- [ ] `php artisan route:list --path=login -v` toont `guest` en `throttle:5,1`.
- [ ] `./vendor/bin/pest tests/Feature/AuthTest.php` is groen.
- [ ] `php artisan test` blijft groen (de voorbeeldtests uit de installatie ook).
- [ ] `curl -s -o /dev/null -w '%{http_code}' -X POST localhost:8000/login -d 'email=a@b.c&password=x'` print `419` — CSRF blokkeert, en dat is goed.
- [ ] `php artisan test --filter=beheerder` print twee groene tests.
