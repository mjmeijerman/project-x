---
title: Controllers
order: 3
slug: controllers
minutes: 35
---

# Controllers

## Wat je hier leert

- Een controller genereren en de zeven resource-methods herkennen.
- Dependency injection in de constructor versus in de action-methode.
- Single-action controllers met `__invoke`.
- Middleware op een controller of op één method.
- De response-types: `View`, `JsonResponse`, `RedirectResponse`, `Response`, en `abort()`.
- Waarom een controller geen query hoort te bouwen en waar je hem dan wél neerzet.

## Uitleg

Symfony-controllers zijn services: ze staan in `services.yaml` (of zijn autowired), je injecteert wat je
nodig hebt en je geeft een `Response` terug. Laravel-controllers zijn gewone classes die de container
voor je oplost — geen registratie, geen tags, geen `AbstractController` met honderden helpers, maar ook
geen `render()` die je verplicht een `Response` teruggeeft.

Deze module gaat over de vorm van een Laravel-controller: wat je in de constructor zet, wanneer je een
single-action controller maakt, hoe middleware eraan hangt, en welke response-types je teruggeeft.
Ook refactor je bestaande code: van closures in de routetabel naar een resource controller.

Genereren gaat met Artisan, en Artisan maakt meteen de juiste mapstructuur:

```bash
php artisan make:controller CourseController
php artisan make:controller CourseController --resource
php artisan make:controller ShowDashboardController --invokable
php artisan make:controller Api/CourseController --api --model=Course
```

Een gegenereerde resource-controller is leeg opzetten na; Laravel vult alleen de signatures:

```php
<?php

namespace App\Http\Controllers;

use App\Models\Course;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CourseController extends Controller
{
    public function index(): View
    {
        return view('courses.index', [
            'courses' => Course::query()->orderBy('title')->paginate(15),
        ]);
    }

    public function show(Course $course): View
    {
        return view('courses.show', compact('course'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'alpha_dash', 'unique:courses,slug'],
        ]);

        $course = Course::create($validated);

        return redirect()
            ->route('courses.show', $course)
            ->with('status', 'Cursus aangemaakt.');
    }
}
```

Twee dingen vallen op als je van Symfony komt. De `Controller`-baseclass is optioneel: je kunt hem
weglaten en de class is nog steeds een controller. En de response is geen verplicht `Response`-object:
Laravel zet een `View` om in een response, en een array in JSON. Dat is gemak en valkuil tegelijk — je
krijgt pas een fout als het type niet klopt, dus zet return-types erin, zeker met Larastan op level 8.

**Injectie.** Constructor-injectie werkt zoals je gewend bent, maar de controller wordt per request één
keer gemaakt, dus alles wat je in de constructor injecteert leeft precies één request:

```php
public function __construct(
    private readonly CourseRepository $courses,
    private readonly CertificateIssuer $certificates,
) {}
```

Injecteer in de action-methode als je iets nodig hebt dat van de route afhangt, of als de class duur is
om te maken:

```php
public function show(Course $course, CertificateIssuer $certificates): View
{
    // ...
}
```

En injecteer `Request` gewoon als typehint — Laravel herkent hem en geeft het huidige request:

```php
public function update(Request $request, Course $course): RedirectResponse
{
    // ...
}
```

**Single-action controllers** zijn de onderschatte optie. Alles wat geen CRUD is (een dashboard, een
export, een webhook) hoort geen methode in een controller met zeven andere te zijn:

```php
// php artisan make:controller IssueCertificateController --invokable
class IssueCertificateController extends Controller
{
    public function __invoke(Request $request, Enrollment $enrollment, CertificateIssuer $issuer): RedirectResponse
    {
        $issuer->issue($enrollment);

        return back()->with('status', 'Certificaat uitgegeven.');
    }
}
```

```php
Route::post('/inschrijvingen/{enrollment}/certificaat', IssueCertificateController::class)
    ->name('enrollments.certificate');
```

Wanneer kies je een resource-controller en wanneer een single-action? De vuistregel: een resource is een
CRUD op één entiteit met de zeven standaardacties. Zodra een actie iets anders doet dan lezen of schrijven
van die entiteit — een CSV-export, een rapport, een `POST /cursussen/{course}/publiceer` — is een
single-action controller beter leesbaar én beter te routeren
(`Route::post('/cursussen/{course}/publiceer', PublishCourseController::class)`). Je wint er twee dingen
mee: de class-naam vertelt wat er gebeurt, en de controller heeft geen `$this->authorize()`-rommel meer
nodig om de andere acties te beschermen.

**Middleware op een controller.** In Laravel 11+ gebruik je `HasMiddleware` in plaats van de oude
`$this->middleware()` in de constructor:

```php
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

class CourseController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('auth', except: ['index', 'show']),
            new Middleware('can:manage,course', only: ['update', 'destroy']),
        ];
    }
}
```

In Laravel 10 en eerder was het `$this->middleware('auth')->except([...])` in de constructor. Beide
werken nog; de nieuwe vorm is statisch en dus testbaar zonder de controller te instantieren.

De `Controller`-baseclass geeft je een paar helpers (`middleware()`, `authorize()`), maar verder is hij
leeg. Wat je uit Symfony's `AbstractController` mist, is de dwang om een `Response` terug te geven.
Laravel's router zet je return-waarde om: een `View` wordt HTML, een array wordt JSON, een string wordt
een 200 met die string. Daarom zijn return-types hier geen luxe: met Larastan op level 8 (fase 2, module
12) is `: View` het verschil tussen een groene pipeline en een analyse die bij elke actie stopt.

Nog een gewoonte die je meeneemt en die blijft werken: **POST-redirect-GET**. Na een geslaagde `store()`
doe je `redirect()->route(...)`, niet `return view(...)`. Anders ververst de gebruiker zijn POST en maak
je twee cursussen. `->with('status', ...)` is Laravel's flash, en in Blade lees je hem met
`session('status')`.

**Responses.** Dit zijn de types die je het vaakst teruggeeft:

```php
return view('courses.show', compact('course'));          // View → HTML
return response()->json(['data' => $course]);            // JsonResponse
return redirect()->route('courses.index');                // RedirectResponse 302
return redirect()->route('courses.show', $course)->with('status', 'Opgeslagen.');
return back()->withInput()->withErrors(['slug' => 'Bezet.']);
return response()->noContent();                           // 204
abort(403, 'Geen toegang');                               // HttpException
```

**Waar de controller ophoudt.** De grootste pijn bij Laravel is de "fat controller": `index()` met drie
queries, een filter uit de query-string en een `map()` erover. Symfony's antwoord was een repository
of een query-object; Laravel's antwoord is een **scope op het model** of een **query builder-class**.
Een controller hoort te doen: input valideren, één ding aanroepen, een response kiezen. Zie module 06
voor scopes, en module 12 (fase 2) voor de statische analyse die je hierop betrapt.

## Klaar als

- [ ] `php artisan route:list --path=cursussen` toont vier unieke routes, waarvan `courses.export` vóór `courses.show` staat.
- [ ] `php artisan route:cache` slaagt — er staan geen closures meer in `routes/web.php`.
- [ ] `curl -s -o /dev/null -w '%{http_code}' localhost:8000/cursussen/export` print `200`.
- [ ] `curl -s localhost:8000/cursussen/export | head -1` print een CSV-kopregel.
- [ ] `grep -c 'function (' routes/web.php` print `1` of minder (alleen de fallback mag overblijven).
- [ ] `php artisan route:list -v --name=courses.store` toont de middleware `web` en, als je die hebt toegevoegd, `auth`.
