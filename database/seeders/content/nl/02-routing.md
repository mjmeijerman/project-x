---
title: Routing
order: 2
slug: routing
minutes: 40
---

# Routing

## Wat je hier leert

- Routes definiëren met `Route::get`, `Route::post` en de rest, inclusief `Route::view` en `redirect`.
- Route-parameters, optionele parameters en `where`-constraints.
- Route-model binding: impliciet op type, expliciet op kolom, en waarom dat een N+1-vanger is.
- Resource routes en de zeven methods die erbij horen.
- Named routes, `route()` en de fallback-route.
- Debuggen met `php artisan route:list` en waarom closures je `route:cache` breken.

## Uitleg

In Symfony zet je een `#[Route]`-attribuut boven je controller-methode en de router leest je klassen.
In Laravel staat elke route in `routes/web.php` en bevat die regel ook meteen de controller en de
naam. Dat is geen detail: het betekent dat je in één bestand ziet wat je applicatie aan URL's
aanbiedt, zonder tien controllers te openen — en dat je moet wennen aan het idee dat de router geen
klasse maar een bestand is.

Deze module gaat over dat bestand, over parameters, over model binding (Laravel's duurste gemak), en
over de twee commando's waarmee je elke routing-vraag beantwoordt: `route:list` en `route:list -v`.

Een route is een regel in `routes/web.php`:

```php
use App\Http\Controllers\CourseController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => view('welcome'))->name('home');

Route::get('/cursussen', [CourseController::class, 'index'])->name('courses.index');
Route::get('/cursussen/{cursus}', [CourseController::class, 'show'])->name('courses.show');
```

De array-vorm `[Controller::class, 'method']` is de standaard sinds Laravel 8. De oude string-vorm
`'CourseController@index'` werkt nog en komt in legacy-code voor. Een closure-route mag, maar alleen
voor statische dingen: met een closure in je routetabel kun je `php artisan route:cache` niet
gebruiken, en dat is in productie de eerste performance-stap. De vuistregel: **closures alleen voor
prototypes**.

Parameters staan tussen accolades en worden doorgegeven als argumenten, in volgorde:

```php
Route::get('/cursussen/{cursus}/modules/{module}', function (string $cursus, int $module) {
    return "{$cursus} / {$module}";
});
```

Je kunt ze begrenzen met `where`, handig om conflicten tussen routes te vermijden:

```php
Route::get('/cursussen/{cursus}', [CourseController::class, 'show'])
    ->where('cursus', '[a-z0-9-]+');

Route::get('/cursussen/{page}', [CourseController::class, 'index'])
    ->whereNumber('page');
```

En optioneel maken met `?`. Zet optionele parameters altijd achteraan, met een default:

```php
Route::get('/cursussen/{cursus?}', function (?string $cursus = null) {
    return $cursus ?? 'alle cursussen';
});
```

**Route-model binding** is waar Laravel echt anders is dan Doctrine. Je typehint een Eloquent-model en
Laravel zoekt hem op:

```php
Route::get('/cursussen/{course}', [CourseController::class, 'show']);

// App\Http\Controllers\CourseController
public function show(Course $course): View
{
    return view('courses.show', ['course' => $course]);
}
```

De parameternaam moet matchen met de variabele (`{course}` → `$course`). Standaard zoekt Laravel op
`id`; is je slug de identifier, dan override je dat op het model:

```php
// app/Models/Course.php
public function getRouteKeyName(): string
{
    return 'slug';
}
```

Bestaat het record niet, dan geeft Laravel automatisch een 404 — geen `if (null === $course)` meer.
Dat is tegelijk de valkuil: `Course $course` lost één query per route op, en als je daarna in een
loop `$course->modules` gebruikt, doe je er stilletjes één query per module bij. Dat is de N+1 uit
module 06, en hij begint hier.

**Resource routes.** Voor CRUD is er één regel die zeven routes maakt:

```php
Route::resource('cursussen', CourseController::class);

// of, bewust smaller:
Route::resource('cursussen', CourseController::class)->only(['index', 'show']);
Route::resource('cursussen', CourseController::class)->except(['destroy']);
```

Dat levert `cursussen.index`, `cursussen.create`, `cursussen.store`, `cursussen.show`,
`cursussen.edit`, `cursussen.update`, `cursussen.destroy` op, met de juiste HTTP-methods. Voor een API
gebruik je `Route::apiResource()`, dat `create` en `edit` weglaat.

**Named routes** zijn niet optioneel in de praktijk: elke `route('courses.show', $course)` in Blade of
in een redirect is een naam, en een typefout is een runtime-error. Laravel lost dat op met
`route:list`, met de `Route::has()`-check in tests, en met Larastan op level 8 in fase 2.

**Fallback.** Onderaan je routetabel:

```php
Route::fallback(function () {
    return response()->view('errors.404', [], 404);
});
```

Zonder fallback krijg je Laravel's eigen 404-pagina. Met fallback kun je hem vormgeven, of — bij een
SPA — alle onbekende paden naar je JavaScript-app sturen. Let op: een fallback vangt ook typfouten in
je eigen routes, dus zet hem echt onderaan.

Twee dingen die je pas mist als je ze nodig hebt: **signed URLs** en **enum binding**. Voor een
e-maillink die niet te raden mag zijn gebruik je `URL::temporarySignedRoute()` en in de route de
middleware `signed`; Laravel controleert dan de handtekening in de query-string. Voor een status in de
URL — `/cursussen/{course}/{status}` — mag je een PHP-enum typehinten, en Laravel bindt de waarde aan de
enum-case of geeft 404. Beide zijn één regel en besparen je een validatielaag.

Past de standaard binding niet (een samengestelde sleutel, een externe API), dan gebruik je
`Route::bind('course', fn (string $value) => Course::where('uuid', $value)->firstOrFail());` in een
service provider. Doe dat alleen als `getRouteKeyName()` echt niet kan: een expliciete binding is een
extra plek waar iemand moet kijken.

Eén gewoonte die veel Laravel-code slordig maakt: closures in `routes/web.php`. Ze zijn handig voor een
prototype en giftig zodra je `php artisan route:cache` draait — Laravel kan closures niet serialiseren en
weigert de cache. In een project met CI die `route:cache` controleert, is dat een build die stukgaat. De
regel die het waard is om in je `AGENTS.md` te zetten: elke route verwijst naar `[Controller::class,
'methode']`, en closures alleen in een wegwerp-prototype.

Zoek je een route terug, dan is `php artisan route:list --path=cursussen --columns=method,uri,name` een
pak sneller dan het bestand lezen. En let op de statuscodes: een pad dat bestaat maar met de verkeerde
methode wordt aangeroepen geeft **405**, geen 404 — precies zoals in Symfony, en de reden dat een
vergeten `@method('PUT')` in een formulier zich gedraagt als een mysterieuze fout.

**Routes groeperen** doe je met `prefix`, `name` en `middleware`:

```php
Route::prefix('admin')->name('admin.')->middleware('auth')->group(function () {
    Route::get('/cursussen', [Admin\CourseController::class, 'index'])->name('courses.index');
});
```

Sinds Laravel 11 staan API-routes niet meer standaard aan. Wil je ze, dan registreer je in
`bootstrap/app.php` `api: __DIR__.'/../routes/api.php'` en krijg je het `api`-middleware-prefix
automatisch.

Tot slot het commando dat je bij elke routing-vraag als eerste draait:

```bash
php artisan route:list
php artisan route:list -v          # inclusief middleware per route
php artisan route:list --path=cursussen
php artisan route:list --name=courses
```

## Klaar als

- [ ] `php artisan route:list --path=cursussen` toont index, show en de geneste module-route, elk met een eigen naam.
- [ ] `php artisan route:list -v --name=courses.show` toont de middleware `web`.
- [ ] `curl -s -o /dev/null -w '%{http_code}' localhost:8000/cursussen` print `200`.
- [ ] `curl -s -o /dev/null -w '%{http_code}' localhost:8000/cursussen/bestaat-niet` print `404`.
- [ ] `curl -s -o /dev/null -w '%{http_code}' localhost:8000/cursussen/Bestaat!` print `404` (constraint).
- [ ] `php artisan route:cache` slaagt (dus geen closures in je routetabel), gevolgd door `php artisan route:clear`.
